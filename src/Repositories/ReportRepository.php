<?php
declare(strict_types=1);

/**
 * Bölüm 2.5, 2.6, 2.7 & 7: Analitik SQL Raporları (Composition: private PDO $pdo).
 * - GROUP BY / HAVING (Gelir ve katılımcı eşiği)
 * - LEFT JOIN ... WHERE ... IS NULL (Hiç kayıt almayan etkinlikler & kullanılmayan mekanlar)
 * - 4 Tabloluk INNER JOIN (Katılımcı -> Kayıt -> Ödeme -> Etkinlik)
 */
final class ReportRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function getKpiSummary(): array
    {
        $stmt = $this->pdo->query(
            "
            SELECT
                (SELECT COUNT(*) FROM events) AS total_events,
                (SELECT COUNT(*) FROM events WHERE status = 'SOLD_OUT') AS sold_out_events,
                (SELECT COUNT(*) FROM registrations WHERE status = 'CONFIRMED') AS confirmed_registrations,
                (SELECT COALESCE(SUM(amount), 0) FROM payments WHERE payment_status = 'PAID') AS total_revenue,
                (
                    SELECT COUNT(*)
                    FROM events AS e
                    LEFT JOIN registrations AS r
                        ON r.event_id = e.event_id AND r.status = 'CONFIRMED'
                    WHERE r.registration_id IS NULL
                ) AS zero_reg_events
            "
        );
        return $stmt->fetch() ?: [];
    }

    /**
     * Rapor 1: GROUP BY + HAVING ile etkinlik bazlı gelir ve doluluk performansı.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getEventRevenueReport(
        float $minRevenue = 0.0,
        int $minAttendees = 1,
        float $minOccupancyPct = 0.0
    ): array {
        $sql = "
            SELECT
                e.event_id,
                e.title,
                e.event_type,
                e.capacity,
                e.remaining_seats,
                e.ticket_price,
                e.status,
                v.city AS venue_city,
                COUNT(r.registration_id) AS confirmed_count,
                ROUND((COUNT(r.registration_id) / e.capacity) * 100, 1) AS occupancy_pct,
                COALESCE(SUM(p.amount), 0) AS total_revenue
            FROM events AS e
            INNER JOIN venues AS v ON v.venue_id = e.venue_id
            INNER JOIN registrations AS r ON r.event_id = e.event_id AND r.status = 'CONFIRMED'
            INNER JOIN payments AS p ON p.registration_id = r.registration_id AND p.payment_status = 'PAID'
            GROUP BY e.event_id, e.title, e.event_type, e.capacity, e.remaining_seats, e.ticket_price, e.status, v.city
            HAVING total_revenue >= :min_revenue
               AND confirmed_count >= :min_attendees
               AND occupancy_pct >= :min_occupancy
            ORDER BY total_revenue DESC, confirmed_count DESC, e.event_id ASC
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':min_revenue', number_format($minRevenue, 2, '.', ''), PDO::PARAM_STR);
        $stmt->bindValue(':min_attendees', $minAttendees, PDO::PARAM_INT);
        $stmt->bindValue(':min_occupancy', number_format($minOccupancyPct, 1, '.', ''), PDO::PARAM_STR);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /**
     * Rapor 2: Çoktan Çoğa (tags -> event_tags -> events -> registrations -> payments) GROUP BY + HAVING.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getTagPerformanceReport(int $minEvents = 1): array
    {
        $sql = "
            SELECT
                t.tag_id,
                t.name,
                t.color_hex,
                COUNT(DISTINCT et.event_id) AS event_count,
                COUNT(DISTINCT r.registration_id) AS total_registrations,
                COALESCE(SUM(p.amount), 0) AS total_revenue
            FROM tags AS t
            LEFT JOIN event_tags AS et ON et.tag_id = t.tag_id
            LEFT JOIN registrations AS r ON r.event_id = et.event_id AND r.status = 'CONFIRMED'
            LEFT JOIN payments AS p ON p.registration_id = r.registration_id AND p.payment_status = 'PAID'
            GROUP BY t.tag_id, t.name, t.color_hex
            HAVING event_count >= :min_events
            ORDER BY total_revenue DESC, total_registrations DESC, t.name ASC
        ";
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':min_events', $minEvents, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /**
     * Rapor 3 (Bölüm 2.6): LEFT JOIN ... WHERE r.registration_id IS NULL
     * Henüz hiç onaylı kayıt almamış etkinlikleri tespit eder.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getZeroRegistrationEvents(): array
    {
        $stmt = $this->pdo->query(
            "
            SELECT
                e.event_id,
                e.title,
                e.event_type,
                e.capacity,
                e.ticket_price,
                e.starts_at,
                v.name AS venue_name,
                v.city AS venue_city
            FROM events AS e
            INNER JOIN venues AS v ON v.venue_id = e.venue_id
            LEFT JOIN registrations AS r
                ON r.event_id = e.event_id AND r.status = 'CONFIRMED'
            WHERE r.registration_id IS NULL
            ORDER BY e.starts_at ASC, e.event_id ASC
            "
        );
        return $stmt->fetchAll();
    }

    /**
     * Rapor 4 (Bölüm 2.6): LEFT JOIN ... WHERE e.event_id IS NULL
     * Henüz hiçbir etkinlik planlanmamış boş mekanları listeler.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getUnusedVenues(): array
    {
        $stmt = $this->pdo->query(
            "
            SELECT v.venue_id, v.name, v.city, v.max_capacity, v.is_online
            FROM venues AS v
            LEFT JOIN events AS e ON e.venue_id = v.venue_id
            WHERE e.event_id IS NULL
            ORDER BY v.venue_id ASC
            "
        );
        return $stmt->fetchAll();
    }

    /**
     * Rapor 5 (Bölüm 2.5): 4 Tabloluk INNER JOIN (attendees -> registrations -> payments -> events).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getFourTableRegistrationHistory(int $limit = 15): array
    {
        $stmt = $this->pdo->prepare(
            "
            SELECT
                r.registration_id,
                r.ticket_code,
                r.status AS reg_status,
                r.registered_at,
                a.full_name AS attendee_name,
                e.event_id,
                e.title AS event_title,
                p.amount,
                p.payment_method,
                p.payment_status
            FROM attendees AS a
            INNER JOIN registrations AS r ON a.attendee_id = r.attendee_id
            INNER JOIN payments AS p ON r.registration_id = p.registration_id
            INNER JOIN events AS e ON r.event_id = e.event_id
            ORDER BY r.registered_at DESC, r.registration_id DESC
            LIMIT :limit
            "
        );
        $stmt->bindValue(':limit', max(1, min(100, $limit)), PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /**
     * @return array{logs: array<int, array<string, mixed>>, actions: array<int, string>}
     */
    public function listAuditLogs(string $action = '', int $limit = 80): array
    {
        $where = '1 = 1';
        if ($action !== '') {
            $where = 'l.action = :action';
        }

        $stmt = $this->pdo->prepare(
            "
            SELECT
                l.log_id,
                l.action,
                l.entity_type,
                l.entity_id,
                l.details,
                l.created_at,
                COALESCE(a.full_name, 'Sistem') AS actor_name
            FROM audit_logs AS l
            LEFT JOIN attendees AS a ON a.attendee_id = l.attendee_id
            WHERE {$where}
            ORDER BY l.created_at DESC, l.log_id DESC
            LIMIT :limit
            "
        );
        if ($action !== '') {
            $stmt->bindValue(':action', $action, PDO::PARAM_STR);
        }
        $stmt->bindValue(':limit', max(1, min(200, $limit)), PDO::PARAM_INT);
        $stmt->execute();

        $actions = $this->pdo->query('SELECT DISTINCT action FROM audit_logs ORDER BY action ASC')
            ->fetchAll(PDO::FETCH_COLUMN);

        return [
            'logs' => $stmt->fetchAll(),
            'actions' => array_map('strval', $actions),
        ];
    }
}
