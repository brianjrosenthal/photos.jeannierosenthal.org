<?php
declare(strict_types=1);

class ActivityLog
{
    public function __construct(private PDO $pdo)
    {
    }

    public function record(?UserContext $ctx, string $action, ?string $entityType = null, ?int $entityId = null, array $details = []): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO activity_log (user_id, is_super_login, action, entity_type, entity_id, details, ip_address)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $statement->execute([
            $ctx?->userId,
            $ctx?->isSuperLogin ? 1 : 0,
            $action,
            $entityType,
            $entityId,
            $details ? json_encode($details) : null,
            $_SERVER['REMOTE_ADDR'] ?? null,
        ]);
    }

    public function listRecentEntries(int $limit = 100): array
    {
        $statement = $this->pdo->prepare(
            'SELECT a.*, u.name AS user_name FROM activity_log a LEFT JOIN users u ON u.id = a.user_id
             ORDER BY a.id DESC LIMIT ' . max(1, min($limit, 1000))
        );
        $statement->execute();
        return $statement->fetchAll();
    }
}
