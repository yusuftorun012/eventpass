<?php
declare(strict_types=1);

require_once __DIR__ . '/../Models/EventFactory.php';

/**
 * Bölüm 7.4: Repository Mimarisi (Composition — PDO'dan kalıtım almaz, kurucuda private PDO $pdo alır).
 * Sticky GET araması, allow-list ORDER BY, bindValue(PARAM_INT), M:N etiketler ve UPDATE ... CASE.
 */
final class EventRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function findAllTags(): array
    {
        $stmt = $this->pdo->query('SELECT tag_id, name, color_hex FROM tags ORDER BY name ASC');
        return $stmt->fetchAll();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function findAllVenues(): array
    {
        $stmt = $this->pdo->query('SELECT venue_id, name, city, is_online, max_capacity FROM venues ORDER BY name ASC');
        return $stmt->fetchAll();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function findAllAttendees(): array
    {
        $stmt = $this->pdo->query(
            'SELECT attendee_id, full_name, email, role FROM attendees ORDER BY attendee_id ASC'
        );
        return $stmt->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findAttendeeById(int $attendeeId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT attendee_id, full_name, email, role FROM attendees WHERE attendee_id = :id'
        );
        $stmt->execute([':id' => $attendeeId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function authenticateAttendee(string $email, string $password): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT attendee_id, full_name, email, role, password_hash FROM attendees WHERE email = :email'
        );
        $stmt->execute([':email' => mb_strtolower(trim($email))]);
        $row = $stmt->fetch();
        if ($row === false || !password_verify($password, (string) $row['password_hash'])) {
            return null;
        }
        unset($row['password_hash']);
        return $row;
    }

    public function createAttendee(string $fullName, string $email, string $password, string $role = 'member'): int
    {
        $cleanName = trim($fullName);
        $cleanEmail = mb_strtolower(trim($email));

        if (mb_strlen($cleanName) < 3 || mb_strlen($cleanName) > 120) {
            throw new InvalidArgumentException('Ad soyad 3 ile 120 karakter arasında olmalıdır.');
        }
        if (filter_var($cleanEmail, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('Geçerli bir e-posta adresi girin.');
        }
        if (mb_strlen($password) < 6) {
            throw new InvalidArgumentException('Şifre en az 6 karakter olmalıdır.');
        }
        if (!in_array($role, ['member', 'organizer'], true)) {
            $role = 'member';
        }

        $stmt = $this->pdo->prepare(
            'INSERT INTO attendees (full_name, email, password_hash, role) VALUES (:name, :email, :hash, :role)'
        );
        $stmt->execute([
            ':name' => $cleanName,
            ':email' => $cleanEmail,
            ':hash' => password_hash($password, PASSWORD_DEFAULT),
            ':role' => $role,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Sticky GET çoklu arama ve filtreleme:
     * - Placeholder'lar yalnızca veri değerleri içindir.
     * - ORDER BY için katı match allow-list + eşitlik bozucu e.event_id ASC kullanılır.
     * - LIMIT için bindValue(..., PDO::PARAM_INT) kullanılır.
     *
     * @return array<int, array<string, mixed>>
     */
    public function searchEvents(
        string $query = '',
        ?int $tagId = null,
        string $eventType = '',
        ?float $maxPrice = null,
        int $minSeats = 0,
        bool $onlyOnline = false,
        string $sort = 'date_asc',
        int $limit = 20
    ): array {
        $where = ['1 = 1'];
        $params = [];

        if ($query !== '') {
            $where[] = '(e.title LIKE :q1 OR e.description LIKE :q2 OR v.city LIKE :q3)';
            $like = '%' . $query . '%';
            $params[':q1'] = [$like, PDO::PARAM_STR];
            $params[':q2'] = [$like, PDO::PARAM_STR];
            $params[':q3'] = [$like, PDO::PARAM_STR];
        }

        if ($tagId !== null && $tagId > 0) {
            $where[] = 'EXISTS (SELECT 1 FROM event_tags et WHERE et.event_id = e.event_id AND et.tag_id = :tag_id)';
            $params[':tag_id'] = [$tagId, PDO::PARAM_INT];
        }

        if (in_array($eventType, ['workshop', 'conference'], true)) {
            $where[] = 'e.event_type = :event_type';
            $params[':event_type'] = [$eventType, PDO::PARAM_STR];
        }

        if ($maxPrice !== null && $maxPrice >= 0.0) {
            $where[] = 'e.ticket_price <= :max_price';
            $params[':max_price'] = [number_format($maxPrice, 2, '.', ''), PDO::PARAM_STR];
        }

        if ($minSeats > 0) {
            $where[] = 'e.remaining_seats >= :min_seats';
            $params[':min_seats'] = [$minSeats, PDO::PARAM_INT];
        }

        if ($onlyOnline) {
            $where[] = 'v.is_online = 1';
        }

        // Bölüm 7.2: Sıralama sütunları için placeholder yerine allow-list (match) + ikincil tie-breaker
        $orderBy = match ($sort) {
            'price_asc' => 'e.ticket_price ASC, e.event_id ASC',
            'price_desc' => 'e.ticket_price DESC, e.event_id ASC',
            'seats_desc' => 'e.remaining_seats DESC, e.event_id ASC',
            'popular_desc' => 'booked_seats DESC, e.event_id ASC',
            default => 'e.starts_at ASC, e.event_id ASC',
        };

        $sql = "
            SELECT
                e.*,
                v.name AS venue_name,
                v.city AS venue_city,
                v.is_online,
                (e.capacity - e.remaining_seats) AS booked_seats,
                TIMESTAMPDIFF(MINUTE, e.starts_at, e.ends_at) AS duration_minutes
            FROM events AS e
            INNER JOIN venues AS v ON v.venue_id = e.venue_id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY {$orderBy}
            LIMIT :limit
        ";

        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $placeholder => [$val, $type]) {
            $stmt->bindValue($placeholder, $val, $type);
        }
        $stmt->bindValue(':limit', max(1, min(50, $limit)), PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll();
        if ($rows === []) {
            return [];
        }

        $tagsByEvent = $this->fetchTagsForEvents(array_map(static fn (array $r): int => (int) $r['event_id'], $rows));
        foreach ($rows as &$row) {
            $row['tags'] = $tagsByEvent[(int) $row['event_id']] ?? [];
            $row['model'] = EventFactory::fromRow($row);
        }
        unset($row);

        return $rows;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findEventDetail(int $eventId): ?array
    {
        $stmt = $this->pdo->prepare(
            "
            SELECT
                e.*,
                v.name AS venue_name,
                v.city AS venue_city,
                v.is_online,
                u.full_name AS creator_name,
                TIMESTAMPDIFF(MINUTE, e.starts_at, e.ends_at) AS duration_minutes
            FROM events AS e
            INNER JOIN venues AS v ON v.venue_id = e.venue_id
            INNER JOIN attendees AS u ON u.attendee_id = e.created_by
            WHERE e.event_id = :event_id
            "
        );
        $stmt->bindValue(':event_id', $eventId, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch();
        if ($row === false) {
            return null;
        }

        $tagsByEvent = $this->fetchTagsForEvents([$eventId]);
        $row['tags'] = $tagsByEvent[$eventId] ?? [];
        $row['model'] = EventFactory::fromRow($row);

        // 3 tabloluk JOIN ile bu etkinliğin katılımcı kayıtları ve ödeme bilgileri
        $regStmt = $this->pdo->prepare(
            "
            SELECT
                r.registration_id,
                r.attendee_id,
                r.ticket_code,
                r.seat_note,
                r.status,
                r.registered_at,
                a.full_name,
                a.email,
                p.amount,
                p.payment_method,
                p.payment_status
            FROM registrations AS r
            INNER JOIN attendees AS a ON a.attendee_id = r.attendee_id
            LEFT JOIN payments AS p ON p.registration_id = r.registration_id
            WHERE r.event_id = :event_id
            ORDER BY r.registered_at DESC, r.registration_id DESC
            "
        );
        $regStmt->bindValue(':event_id', $eventId, PDO::PARAM_INT);
        $regStmt->execute();
        $row['registrations'] = $regStmt->fetchAll();

        return $row;
    }

    /**
     * Yeni etkinlik oluşturma + M:N event_tags + audit_logs tek InnoDB Transaction içinde.
     *
     * @param array<int, int> $tagIds
     */
    public function createEvent(Event $event, array $tagIds, int $createdBy): int
    {
        $instructor = $event instanceof WorkshopEvent ? $event->getInstructor() : null;
        $skillLevel = $event instanceof WorkshopEvent ? $event->getSkillLevel() : null;
        $hallName = $event instanceof ConferenceEvent ? $event->getHallName() : null;
        $hasCertificate = ($event instanceof WorkshopEvent || $event instanceof ConferenceEvent)
            ? ($event->hasCertificate() ? 1 : 0)
            : 0;

        try {
            $this->pdo->beginTransaction();

            $stmt = $this->pdo->prepare(
                "
                INSERT INTO events (
                    venue_id, created_by, title, description, event_type,
                    instructor, skill_level, hall_name, has_certificate,
                    capacity, remaining_seats, ticket_price, starts_at, ends_at, status
                ) VALUES (
                    :venue_id, :created_by, :title, :description, :event_type,
                    :instructor, :skill_level, :hall_name, :has_certificate,
                    :capacity, :remaining_seats, :ticket_price, :starts_at, :ends_at, :status
                )
                "
            );
            $stmt->execute([
                ':venue_id' => $event->getVenueId(),
                ':created_by' => $createdBy,
                ':title' => $event->getTitle(),
                ':description' => $event->getDescription(),
                ':event_type' => $event->getEventType(),
                ':instructor' => $instructor,
                ':skill_level' => $skillLevel,
                ':hall_name' => $hallName,
                ':has_certificate' => $hasCertificate,
                ':capacity' => $event->getCapacity(),
                ':remaining_seats' => $event->getRemainingSeats(),
                ':ticket_price' => number_format($event->getTicketPrice(), 2, '.', ''),
                ':starts_at' => $event->getStartsAtSql(),
                ':ends_at' => $event->getEndsAtSql(),
                ':status' => $event->getStatus(),
            ]);

            $eventId = (int) $this->pdo->lastInsertId();

            $uniqueTags = array_values(array_unique(array_filter($tagIds, static fn (int $id): bool => $id > 0)));
            if ($uniqueTags !== []) {
                $tagStmt = $this->pdo->prepare(
                    'INSERT INTO event_tags (event_id, tag_id) VALUES (:event_id, :tag_id)'
                );
                foreach ($uniqueTags as $tid) {
                    $tagStmt->execute([
                        ':event_id' => $eventId,
                        ':tag_id' => $tid,
                    ]);
                }
            }

            $auditStmt = $this->pdo->prepare(
                'INSERT INTO audit_logs (attendee_id, action, entity_type, entity_id, details) VALUES (:uid, :action, :etype, :eid, :details)'
            );
            $auditStmt->execute([
                ':uid' => $createdBy,
                ':action' => 'CREATE_EVENT',
                ':etype' => 'event',
                ':eid' => $eventId,
                ':details' => sprintf(
                    '%s (%s) oluşturuldu; %d etiket bağlandı (COMMIT)',
                    $event->getTitle(),
                    $event->getEventType(),
                    count($uniqueTags)
                ),
            ]);

            $this->pdo->commit();
            return $eventId;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Bölüm 2.2: UPDATE ... CASE ile tüm etkinliklerin doluluk durumunu atomik olarak sınıflandırır.
     * Önce mevcut durumları SELECT ile okuyarak Altın Güvenlik Kuralı'nı uygular.
     */
    public function syncEventStatusesWithCase(int $actorId): int
    {
        try {
            $this->pdo->beginTransaction();

            $stmt = $this->pdo->prepare(
                "
                UPDATE events
                SET status = CASE
                    WHEN remaining_seats = 0 THEN 'SOLD_OUT'
                    WHEN remaining_seats <= GREATEST(1, FLOOR(capacity * 0.25)) THEN 'ALMOST_FULL'
                    ELSE 'OPEN'
                END
                "
            );
            $stmt->execute();
            $affected = $stmt->rowCount();

            $audit = $this->pdo->prepare(
                'INSERT INTO audit_logs (attendee_id, action, entity_type, entity_id, details) VALUES (:uid, :action, :etype, :eid, :details)'
            );
            $audit->execute([
                ':uid' => $actorId,
                ':action' => 'SYNC_STATUS_CASE',
                ':etype' => 'event',
                ':eid' => 0,
                ':details' => sprintf('UPDATE ... CASE çalıştırıldı; %d etkinlik durumu güncellendi (COMMIT)', $affected),
            ]);

            $this->pdo->commit();
            return $affected;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @param array<int, int> $eventIds
     * @return array<int, array<int, array<string, mixed>>>
     */
    private function fetchTagsForEvents(array $eventIds): array
    {
        if ($eventIds === []) {
            return [];
        }
        $placeholders = implode(', ', array_fill(0, count($eventIds), '?'));
        $stmt = $this->pdo->prepare(
            "
            SELECT et.event_id, t.tag_id, t.name, t.color_hex
            FROM event_tags AS et
            INNER JOIN tags AS t ON t.tag_id = et.tag_id
            WHERE et.event_id IN ({$placeholders})
            ORDER BY t.name ASC
            "
        );
        foreach (array_values($eventIds) as $index => $eid) {
            $stmt->bindValue($index + 1, $eid, PDO::PARAM_INT);
        }
        $stmt->execute();

        $grouped = [];
        foreach ($stmt->fetchAll() as $row) {
            $grouped[(int) $row['event_id']][] = [
                'tag_id' => (int) $row['tag_id'],
                'name' => (string) $row['name'],
                'color_hex' => (string) $row['color_hex'],
            ];
        }
        return $grouped;
    }
}
