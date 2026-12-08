<?php
declare(strict_types=1);

require_once __DIR__ . '/WorkshopEvent.php';
require_once __DIR__ . '/ConferenceEvent.php';

/**
 * Veritabanı satırından (FETCH_ASSOC) uygun alt sınıf nesnesini (WorkshopEvent / ConferenceEvent) üretir.
 */
final class EventFactory
{
    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): Event
    {
        $type = (string) ($row['event_type'] ?? 'workshop');
        $venueId = (int) $row['venue_id'];
        $title = (string) $row['title'];
        $description = (string) $row['description'];
        $capacity = (int) $row['capacity'];
        $remaining = (int) $row['remaining_seats'];
        $price = (float) $row['ticket_price'];
        $startsAt = (string) $row['starts_at'];
        $endsAt = (string) $row['ends_at'];
        $status = (string) ($row['status'] ?? 'OPEN');
        $eventId = isset($row['event_id']) ? (int) $row['event_id'] : null;
        $hasCert = (bool) ($row['has_certificate'] ?? false);

        if ($type === 'conference') {
            return new ConferenceEvent(
                $venueId,
                $title,
                $description,
                $capacity,
                $remaining,
                $price,
                $startsAt,
                $endsAt,
                (string) ($row['hall_name'] ?: 'Ana Salon'),
                $hasCert,
                $status,
                $eventId
            );
        }

        return new WorkshopEvent(
            $venueId,
            $title,
            $description,
            $capacity,
            $remaining,
            $price,
            $startsAt,
            $endsAt,
            (string) ($row['instructor'] ?: 'Konuk Eğitmen'),
            (string) ($row['skill_level'] ?: 'Intermediate'),
            $hasCert,
            $status,
            $eventId
        );
    }
}
