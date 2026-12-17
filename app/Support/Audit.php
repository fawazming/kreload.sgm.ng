<?php
declare(strict_types=1);

namespace App\Support;

use App\Core\Database;

final class Audit
{
    public static function log(?int $actorId, string $action, string $targetType = '', string $targetId = '', ?array $before = null, ?array $after = null): void
    {
        // Actor 0 is used for automated/system actions; store NULL rather than an invalid FK reference.
        if ($actorId !== null && $actorId <= 0) {
            $actorId = null;
        }
        $stmt = Database::pdo()->prepare('INSERT INTO admin_audit_logs (actor_id, action, target_type, target_id, before_json, after_json, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([
            $actorId, $action, $targetType, $targetId,
            $before !== null ? json_encode($before, JSON_UNESCAPED_SLASHES) : null,
            $after !== null ? json_encode($after, JSON_UNESCAPED_SLASHES) : null,
            Database::now(),
        ]);
    }
}
