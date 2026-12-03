<?php
/**
 * SQLite Database Manager for Hotel Sonamarg Walk Inn
 */

declare(strict_types=1);

namespace Hotel;

use PDO;
use PDOException;

class Database
{
    private PDO $pdo;
    private string $dbPath;

    public function __construct(string $dbPath)
    {
        $this->dbPath = $dbPath;
        $dir = dirname($dbPath);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        try {
            $this->pdo = new PDO('sqlite:' . $this->dbPath);
            $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
            $this->initSchema();
        } catch (PDOException $e) {
            error_log('SQLite Connection Error: ' . $e->getMessage());
            throw new \RuntimeException('Database connection failed: ' . $e->getMessage());
        }
    }

    /**
     * Initializes tables and performance indexes
     */
    private function initSchema(): void
    {
        $sql = "
            CREATE TABLE IF NOT EXISTS enquiries (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                form_type TEXT NOT NULL,
                guest_name TEXT NOT NULL,
                phone TEXT NOT NULL,
                email TEXT,
                room_type TEXT,
                checkin_date TEXT,
                checkout_date TEXT,
                adults_count INTEGER DEFAULT 1,
                children_count INTEGER DEFAULT 0,
                guests_count TEXT,
                special_requests TEXT,
                source_page TEXT,
                ip_address TEXT,
                user_agent TEXT,
                recaptcha_score REAL DEFAULT NULL,
                status TEXT DEFAULT 'new',
                email_sent INTEGER DEFAULT 0,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            );

            CREATE INDEX IF NOT EXISTS idx_enquiries_created_at ON enquiries(created_at);
            CREATE INDEX IF NOT EXISTS idx_enquiries_status ON enquiries(status);
            CREATE INDEX IF NOT EXISTS idx_enquiries_phone ON enquiries(phone);
        ";

        $this->pdo->exec($sql);
    }

    /**
     * Insert a new guest enquiry / booking
     */
    public function saveEnquiry(array $data): int
    {
        $sql = "INSERT INTO enquiries (
            form_type, guest_name, phone, email, room_type,
            checkin_date, checkout_date, adults_count, children_count,
            guests_count, special_requests, source_page, ip_address,
            user_agent, recaptcha_score, status, email_sent
        ) VALUES (
            :form_type, :guest_name, :phone, :email, :room_type,
            :checkin_date, :checkout_date, :adults_count, :children_count,
            :guests_count, :special_requests, :source_page, :ip_address,
            :user_agent, :recaptcha_score, 'new', 0
        )";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':form_type'        => substr((string)($data['form_type'] ?? 'booking'), 0, 50),
            ':guest_name'       => trim((string)($data['guest_name'] ?? '')),
            ':phone'            => trim((string)($data['phone'] ?? '')),
            ':email'            => !empty($data['email']) ? trim((string)$data['email']) : null,
            ':room_type'        => !empty($data['room_type']) ? trim((string)$data['room_type']) : null,
            ':checkin_date'     => !empty($data['checkin_date']) ? (string)$data['checkin_date'] : null,
            ':checkout_date'    => !empty($data['checkout_date']) ? (string)$data['checkout_date'] : null,
            ':adults_count'     => (int)($data['adults_count'] ?? 1),
            ':children_count'   => (int)($data['children_count'] ?? 0),
            ':guests_count'     => !empty($data['guests_count']) ? (string)$data['guests_count'] : null,
            ':special_requests' => !empty($data['special_requests']) ? trim((string)$data['special_requests']) : null,
            ':source_page'      => !empty($data['source_page']) ? trim((string)$data['source_page']) : null,
            ':ip_address'       => (string)($data['ip_address'] ?? '127.0.0.1'),
            ':user_agent'       => substr((string)($data['user_agent'] ?? ''), 0, 255),
            ':recaptcha_score'  => isset($data['recaptcha_score']) ? (float)$data['recaptcha_score'] : null,
        ]);

        return (int)$this->pdo->lastInsertId();
    }

    /**
     * Mark email sent status
     */
    public function markEmailSent(int $id, bool $sent = true): bool
    {
        $stmt = $this->pdo->prepare("UPDATE enquiries SET email_sent = :sent WHERE id = :id");
        return $stmt->execute([':sent' => $sent ? 1 : 0, ':id' => $id]);
    }

    /**
     * Update inquiry status (new, contacted, confirmed, cancelled)
     */
    public function updateStatus(int $id, string $status): bool
    {
        $validStatuses = ['new', 'contacted', 'confirmed', 'cancelled'];
        if (!in_array($status, $validStatuses, true)) {
            return false;
        }

        $stmt = $this->pdo->prepare("UPDATE enquiries SET status = :status WHERE id = :id");
        return $stmt->execute([':status' => $status, ':id' => $id]);
    }

    /**
     * Get paginated list of inquiries
     */
    public function getEnquiries(int $limit = 50, int $offset = 0, ?string $status = null): array
    {
        if ($status && in_array($status, ['new', 'contacted', 'confirmed', 'cancelled'], true)) {
            $stmt = $this->pdo->prepare("
                SELECT * FROM enquiries 
                WHERE status = :status 
                ORDER BY created_at DESC 
                LIMIT :limit OFFSET :offset
            ");
            $stmt->bindValue(':status', $status, PDO::PARAM_STR);
        } else {
            $stmt = $this->pdo->prepare("
                SELECT * FROM enquiries 
                ORDER BY created_at DESC 
                LIMIT :limit OFFSET :offset
            ");
        }

        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /**
     * Total enquiries count
     */
    public function getTotalCount(?string $status = null): int
    {
        if ($status) {
            $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM enquiries WHERE status = :status");
            $stmt->execute([':status' => $status]);
        } else {
            $stmt = $this->pdo->query("SELECT COUNT(*) FROM enquiries");
        }
        return (int)$stmt->fetchColumn();
    }

    /**
     * Export all enquiries as CSV format for Excel
     */
    public function exportCsv(): string
    {
        $stmt = $this->pdo->query("SELECT * FROM enquiries ORDER BY created_at DESC");
        $rows = $stmt->fetchAll();

        $output = fopen('php://temp', 'r+');
        if (!empty($rows)) {
            fputcsv($output, array_keys($rows[0]), ',', '"', '\\');
            foreach ($rows as $row) {
                fputcsv($output, $row, ',', '"', '\\');
            }
        }
        rewind($output);
        $csv = stream_get_contents($output);
        fclose($output);

        return $csv ?: '';
    }
}
