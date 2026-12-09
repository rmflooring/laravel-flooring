<?php

namespace App\Services;

use App\Models\SampleCheckout;
use App\Models\SampleCheckoutCard;
use App\Models\SampleCheckoutCardEvent;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;

/**
 * Encrypted storage for the card a customer leaves as security when borrowing samples.
 *
 * - Uses its own key (CARD_ENCRYPTION_KEY, AES-256-GCM), separate from APP_KEY.
 * - Stores number, expiry and name on card. Never the CVC.
 * - Deleted as soon as everything on the checkout is returned (purgeIfFullyReturned,
 *   called from SampleCheckout's saved/deleted hooks, plus a daily sweep).
 */
class CardVault
{
    public static function isConfigured(): bool
    {
        return self::rawKey() !== null;
    }

    public static function generateKey(): string
    {
        return 'base64:' . base64_encode(Encrypter::generateKey('aes-256-gcm'));
    }

    // ── Validation helpers ───────────────────────────────────────────────

    public static function digits(?string $number): string
    {
        return preg_replace('/\D+/', '', (string) $number);
    }

    public static function passesLuhn(string $digits): bool
    {
        if (! preg_match('/^\d{12,19}$/', $digits)) {
            return false;
        }

        $sum = 0;
        $alt = false;
        for ($i = strlen($digits) - 1; $i >= 0; $i--) {
            $n = (int) $digits[$i];
            if ($alt) {
                $n *= 2;
                if ($n > 9) {
                    $n -= 9;
                }
            }
            $sum += $n;
            $alt = ! $alt;
        }

        return $sum % 10 === 0;
    }

    public static function brand(string $digits): ?string
    {
        return match (true) {
            (bool) preg_match('/^4/', $digits)                          => 'Visa',
            (bool) preg_match('/^(5[1-5]|2[2-7])/', $digits)            => 'Mastercard',
            (bool) preg_match('/^3[47]/', $digits)                      => 'Amex',
            (bool) preg_match('/^(6011|65|64[4-9]|622)/', $digits)      => 'Discover',
            default                                                     => null,
        };
    }

    /**
     * "MM/YY", "MM/YYYY", "MMYY" → [month, 4-digit year], or null if unreadable.
     */
    public static function parseExpiry(?string $expiry): ?array
    {
        if (! preg_match('/^\s*(\d{1,2})\s*[\/\-\s]?\s*(\d{2}|\d{4})\s*$/', (string) $expiry, $m)) {
            return null;
        }

        $month = (int) $m[1];
        $year  = (int) $m[2];
        if ($year < 100) {
            $year += 2000;
        }

        return ($month >= 1 && $month <= 12) ? [$month, $year] : null;
    }

    public static function isExpired(int $month, int $year): bool
    {
        return now()->startOfMonth()->greaterThan(now()->setDate($year, $month, 1)->startOfMonth());
    }

    // ── Store / read / delete ────────────────────────────────────────────

    public function store(string $checkoutNumber, string $number, int $expMonth, int $expYear, string $name, ?int $userId, ?string $ip = null): SampleCheckoutCard
    {
        $digits = self::digits($number);

        $payload = $this->encrypter()->encrypt(json_encode([
            'number' => $digits,
            'expiry' => sprintf('%02d/%02d', $expMonth, $expYear % 100),
            'name'   => trim($name),
        ]), false);

        return DB::transaction(function () use ($checkoutNumber, $digits, $payload, $userId, $ip) {
            $existing = SampleCheckoutCard::where('checkout_number', $checkoutNumber)->lockForUpdate()->first();

            $card = SampleCheckoutCard::updateOrCreate(
                ['checkout_number' => $checkoutNumber],
                [
                    'card_brand'     => self::brand($digits),
                    'card_last_four' => substr($digits, -4),
                    'encrypted_data' => $payload,
                    'entered_by'     => $userId,
                ]
            );

            $this->log($checkoutNumber, $existing ? 'replaced' : 'added', $card->card_last_four, $userId, $ip);

            return $card;
        });
    }

    /**
     * @return array{number: string, expiry: string, name: string}
     */
    public function reveal(SampleCheckoutCard $card): array
    {
        return json_decode($this->encrypter()->decrypt($card->encrypted_data, false), true);
    }

    public function remove(SampleCheckoutCard $card, string $action, ?int $userId, ?string $ip = null): void
    {
        $this->log($card->checkout_number, $action, $card->card_last_four, $userId, $ip);
        $card->delete();
    }

    /**
     * Delete the card once nothing on the checkout is still out. Safe to call any time.
     */
    public function purgeIfFullyReturned(?string $checkoutNumber): bool
    {
        if (! $checkoutNumber) {
            return false;
        }

        $card = SampleCheckoutCard::where('checkout_number', $checkoutNumber)->first();
        if (! $card) {
            return false;
        }

        $stillOut = SampleCheckout::where('checkout_number', $checkoutNumber)->whereNull('returned_at')->exists();
        if ($stillOut) {
            return false;
        }

        $this->remove($card, 'purged', null);

        return true;
    }

    public function log(string $checkoutNumber, string $action, ?string $lastFour, ?int $userId, ?string $ip = null): void
    {
        SampleCheckoutCardEvent::create([
            'checkout_number' => $checkoutNumber,
            'action'          => $action,
            'card_last_four'  => $lastFour,
            'user_id'         => $userId,
            'ip_address'      => $ip,
        ]);
    }

    // ── Internals ────────────────────────────────────────────────────────

    private function encrypter(): Encrypter
    {
        $key = self::rawKey();
        if ($key === null) {
            throw new \RuntimeException('CARD_ENCRYPTION_KEY is not set (or is not a 32-byte base64 key).');
        }

        return new Encrypter($key, 'aes-256-gcm');
    }

    private static function rawKey(): ?string
    {
        $key = (string) config('services.card_vault.key');
        if (str_starts_with($key, 'base64:')) {
            $key = base64_decode(substr($key, 7), true) ?: '';
        }

        return strlen($key) === 32 ? $key : null;
    }
}
