<?php

namespace App\Services\Security;

use App\Models\ActivityLog;
use Illuminate\Support\Facades\Log;

/**
 * Walks the immutable audit log HMAC chain to detect tampering or deletions (SOC 2 CC7.2 / CC8.1).
 */
class AuditVerifier
{
    /**
     * @return array{ok: bool, checked: int, problems: list<string>}
     */
    public function verify(): array
    {
        $prev = null;
        $checked = 0;
        $problems = [];

        ActivityLog::query()->whereNotNull('hash')->orderBy('id')->chunk(1000, function ($rows) use (&$prev, &$checked, &$problems) {
            foreach ($rows as $row) {
                if (! hash_equals($row->hash, $row->computeHash())) {
                    $problems[] = "#{$row->id} {$row->action}: changed after it was written";
                } elseif ($prev !== null && $row->prev_hash !== $prev) {
                    $problems[] = "#{$row->id} {$row->action}: an entry before it was removed or changed";
                }
                $prev = $row->hash;
                $checked++;
            }
        });

        if ($problems) {
            Log::channel('audit')->critical('Audit trail failed verification', ['problems' => array_slice($problems, 0, 50)]);
        }

        return [
            'ok' => $problems === [],
            'checked' => $checked,
            'problems' => $problems,
        ];
    }
}
