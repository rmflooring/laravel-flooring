<?php

namespace App\Services;

use App\Models\Estimate;

/**
 * Next estimate number, "YYYY-NNN" (revisions keep their parent's number). Call inside
 * a DB transaction: the latest number is read with a lock so two people saving at once
 * don't get the same one. Shared by the estimate form and the Agent page.
 */
class EstimateNumberService
{
    public function next(): string
    {
        $year = now()->format('Y');
        $last = Estimate::where('estimate_number', 'like', $year . '-%')
            ->whereNull('parent_estimate_id')
            ->lockForUpdate()
            ->orderBy('estimate_number', 'desc')
            ->value('estimate_number');

        $nextSeq = 1;
        if ($last && preg_match('/^' . $year . '-(\d{3})$/', $last, $m)) {
            $nextSeq = ((int) $m[1]) + 1;
        }

        return $year . '-' . str_pad((string) $nextSeq, 3, '0', STR_PAD_LEFT);
    }
}
