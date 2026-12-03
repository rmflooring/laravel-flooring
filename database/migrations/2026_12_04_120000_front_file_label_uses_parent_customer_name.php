<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Since 2026-07-20 {{customer_name}} prefers the job site client's name, so the
 * Front File Label's "Parent Customer" box showed the job site instead of the
 * parent customer. Point that box at the new {{parent_customer_name}} tag.
 *
 * Only the first {{customer_name}} after the "Parent Customer" heading changes,
 * so the name beside the Job # stays as is. Does nothing if the template was
 * edited so the pattern no longer matches, and is safe to re-run.
 */
return new class extends Migration
{
    private const PATTERN = '/(Parent Customer)((?:(?!\{\{).){0,800}?)\{\{customer_name\}\}/s';

    public function up(): void
    {
        $this->swap(self::PATTERN, '$1$2{{parent_customer_name}}');
    }

    public function down(): void
    {
        $this->swap(
            '/(Parent Customer)((?:(?!\{\{).){0,800}?)\{\{parent_customer_name\}\}/s',
            '$1$2{{customer_name}}'
        );
    }

    private function swap(string $pattern, string $replacement): void
    {
        $templates = DB::table('document_templates')
            ->where('name', 'Front File Label')
            ->get(['id', 'body']);

        foreach ($templates as $template) {
            $body = preg_replace($pattern, $replacement, (string) $template->body, 1);

            if ($body !== null && $body !== $template->body) {
                DB::table('document_templates')
                    ->where('id', $template->id)
                    ->update(['body' => $body, 'updated_at' => now()]);
            }
        }
    }
};
