<?php
declare(strict_types=1);

require_once __DIR__ . '/../Support/SimulatedRollbackException.php';

/**
 * Bölüm 2.3 & 4.5: InnoDB Transaction (beginTransaction / commit / rollBack + FOR UPDATE)
 * Çifte rezervasyon (overbooking) önleme ve atomik bilet iptali + kontenjan iadesi.
 */
final class RegistrationRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /**
     * Atomik Bilet Rezervasyonu:
     * 1. SELECT ... FOR UPDATE ile etkinlik satırını kilitle
     * 2. Kontenjan & mükerrer kayıt kontrolü
     * 3. remaining_seats - 1 ve status güncelle (CASE)
     * 4. registrations tablosuna bilet kaydı (INSERT)
     * 5. payments tablosuna ödeme kaydı (INSERT)
     * 6. (Opsiyonel demo) simulateError=true ise kasıtlı istisna -> ROLLBACK
     * 7. audit_logs kaydı (INSERT) + COMMIT
     *
     * @return array{registration_id: int, ticket_code: string, amount: float}
     */
    public function bookTicket(
        int $eventId,
        int $attendeeId,
        string $seatNote,
        string $paymentMethod,
        bool $simulateError = false
    ): array {
        $cleanNote = trim($seatNote);
        if (mb_strlen($cleanNote) > 120) {
            throw new InvalidArgumentException('Koltuk / katılım notu en fazla 120 karakter olabilir.');
        }

        if (!in_array($paymentMethod, ['CARD', 'TRANSFER', 'FREE'], true)) {
            throw new InvalidArgumentException('Geçersiz ödeme yöntemi seçildi.');
        }

        try {
            $this->pdo->beginTransaction();

            // 1. Satır kilitleme (InnoDB Row-Level Lock)
            $lockStmt = $this->pdo->prepare(
                'SELECT event_id, title, capacity, remaining_seats, ticket_price FROM events WHERE event_id = :event_id FOR UPDATE'
            );
            $lockStmt->bindValue(':event_id', $eventId, PDO::PARAM_INT);
            $lockStmt->execute();
            $event = $lockStmt->fetch();

            if ($event === false) {
                throw new InvalidArgumentException('Seçilen etkinlik bulunamadı.');
            }

            // 2. Aynı katılımcının aynı etkinliğe aktif mükerrer kaydını engelle
            $dupStmt = $this->pdo->prepare(
                "SELECT registration_id FROM registrations WHERE event_id = :event_id AND attendee_id = :attendee_id AND status = 'CONFIRMED' LIMIT 1"
            );
            $dupStmt->execute([
                ':event_id' => $eventId,
                ':attendee_id' => $attendeeId,
            ]);
            if ($dupStmt->fetch() !== false) {
                throw new DomainException('Bu etkinlik için zaten onaylı bir biletiniz bulunuyor.');
            }

            // 3. Kontenjan kontrolü (Overbooking engeli)
            $remaining = (int) $event['remaining_seats'];
            if ($remaining <= 0) {
                throw new DomainException('Bu etkinliğin kontenjanı tamamen dolmuştur (SOLD_OUT).');
            }

            // 4. Kontenjanı 1 azalt ve yeni remaining_seats değerine göre durumu CASE ile güncelle
            $updateEvent = $this->pdo->prepare(
                "
                UPDATE events
                SET remaining_seats = remaining_seats - 1,
                    status = CASE
                        WHEN remaining_seats = 0 THEN 'SOLD_OUT'
                        WHEN remaining_seats <= GREATEST(1, FLOOR(capacity * 0.25)) THEN 'ALMOST_FULL'
                        ELSE 'OPEN'
                    END
                WHERE event_id = :event_id AND remaining_seats > 0
                "
            );
            $updateEvent->bindValue(':event_id', $eventId, PDO::PARAM_INT);
            $updateEvent->execute();

            if ($updateEvent->rowCount() !== 1) {
                throw new DomainException('Kontenjan güncellenemedi; lütfen tekrar deneyin.');
            }

            // 5. Bilet kaydını ekle
            $ticketCode = sprintf('EP-%s-%04d', date('Y'), random_int(1000, 9999));
            $regStmt = $this->pdo->prepare(
                "
                INSERT INTO registrations (event_id, attendee_id, ticket_code, seat_note, status)
                VALUES (:event_id, :attendee_id, :ticket_code, :seat_note, 'CONFIRMED')
                "
            );
            $regStmt->execute([
                ':event_id' => $eventId,
                ':attendee_id' => $attendeeId,
                ':ticket_code' => $ticketCode,
                ':seat_note' => $cleanNote,
            ]);
            $registrationId = (int) $this->pdo->lastInsertId();

            // 6. Ödeme kaydını ekle
            $amount = (float) $event['ticket_price'];
            $finalMethod = $amount <= 0.0 ? 'FREE' : ($paymentMethod === 'FREE' ? 'CARD' : $paymentMethod);
            $payStmt = $this->pdo->prepare(
                "
                INSERT INTO payments (registration_id, amount, payment_method, payment_status)
                VALUES (:reg_id, :amount, :method, 'PAID')
                "
            );
            $payStmt->execute([
                ':reg_id' => $registrationId,
                ':amount' => number_format($amount, 2, '.', ''),
                ':method' => $finalMethod,
            ]);

            // Sunum / Savunma Demo Modu: Adım 7 öncesi kasıtlı hata -> ROLLBACK kanıtı!
            if ($simulateError) {
                throw new SimulatedRollbackException(
                    'Simüle edilmiş ödeme/denetim hatası! InnoDB ROLLBACK tetiklendi: '
                    . 'kontenjan geri yüklendi, yarım bilet ve ödeme kaydı oluşmadı.'
                );
            }

            // 7. Denetim kaydı (audit_logs)
            $auditStmt = $this->pdo->prepare(
                'INSERT INTO audit_logs (attendee_id, action, entity_type, entity_id, details) VALUES (:uid, :action, :etype, :eid, :details)'
            );
            $auditStmt->execute([
                ':uid' => $attendeeId,
                ':action' => 'REGISTER_TICKET',
                ':etype' => 'registration',
                ':eid' => $registrationId,
                ':details' => sprintf(
                    '%s bileti kesildi (%s, %.2f TL); kalan koltuk: %d (COMMIT)',
                    $ticketCode,
                    (string) $event['title'],
                    $amount,
                    $remaining - 1
                ),
            ]);

            $this->pdo->commit();

            return [
                'registration_id' => $registrationId,
                'ticket_code' => $ticketCode,
                'amount' => $amount,
            ];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Atomik Bilet İptali: kaydı CANCELLED, ödemeyi REFUNDED yapar, kontenjanı +1 iade eder ve loglar.
     * Yetkilendirme (Authorization): Sadece bilet sahibi veya admin/organizer iptal edebilir.
     */
    public function cancelRegistration(int $registrationId, int $actorId, bool $isManager = false): int
    {
        try {
            $this->pdo->beginTransaction();

            $stmt = $this->pdo->prepare(
                "
                SELECT r.registration_id, r.event_id, r.attendee_id, r.ticket_code, r.status
                FROM registrations AS r
                WHERE r.registration_id = :reg_id
                FOR UPDATE
                "
            );
            $stmt->bindValue(':reg_id', $registrationId, PDO::PARAM_INT);
            $stmt->execute();
            $reg = $stmt->fetch();

            if ($reg === false) {
                throw new InvalidArgumentException('İptal edilecek bilet kaydı bulunamadı.');
            }
            if (!$isManager && (int) $reg['attendee_id'] !== $actorId) {
                throw new DomainException('Yetkisiz işlem (Authorization): Başka bir katılımcının biletini iptal edemezsiniz.');
            }
            if ($reg['status'] !== 'CONFIRMED') {
                throw new DomainException('Bu bilet zaten iptal edilmiş.');
            }

            $eventId = (int) $reg['event_id'];

            $this->pdo->prepare("UPDATE registrations SET status = 'CANCELLED' WHERE registration_id = :id")
                ->execute([':id' => $registrationId]);

            $this->pdo->prepare("UPDATE payments SET payment_status = 'REFUNDED' WHERE registration_id = :id")
                ->execute([':id' => $registrationId]);

            $this->pdo->prepare(
                "
                UPDATE events
                SET remaining_seats = LEAST(capacity, remaining_seats + 1),
                    status = CASE
                        WHEN remaining_seats = 0 THEN 'SOLD_OUT'
                        WHEN remaining_seats <= GREATEST(1, FLOOR(capacity * 0.25)) THEN 'ALMOST_FULL'
                        ELSE 'OPEN'
                    END
                WHERE event_id = :event_id
                "
            )->execute([':event_id' => $eventId]);

            $this->pdo->prepare(
                'INSERT INTO audit_logs (attendee_id, action, entity_type, entity_id, details) VALUES (:uid, :action, :etype, :eid, :details)'
            )->execute([
                ':uid' => $actorId,
                ':action' => 'CANCEL_TICKET',
                ':etype' => 'registration',
                ':eid' => $registrationId,
                ':details' => sprintf('%s bileti iptal edildi, ödeme iade edildi ve koltuk geri açıldı (COMMIT)', (string) $reg['ticket_code']),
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
}
