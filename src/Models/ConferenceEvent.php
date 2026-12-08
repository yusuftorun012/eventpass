<?php
declare(strict_types=1);

require_once __DIR__ . '/Event.php';

/**
 * Bölüm 6.2: Kalıtım (Inheritance) — Gerçek "is-a" ilişkisi: ConferenceEvent bir Event'tır.
 */
final class ConferenceEvent extends Event
{
    private string $hallName;
    private bool $hasCertificate;

    public function __construct(
        int $venueId,
        string $title,
        string $description,
        int $capacity,
        int $remainingSeats,
        float $ticketPrice,
        string $startsAt,
        string $endsAt,
        string $hallName,
        bool $hasCertificate = true,
        string $status = 'OPEN',
        ?int $eventId = null
    ) {
        parent::__construct(
            $venueId,
            $title,
            $description,
            $capacity,
            $remainingSeats,
            $ticketPrice,
            $startsAt,
            $endsAt,
            $status,
            $eventId
        );

        $this->hallName = $this->normalizeRequiredText($hallName, 'Salon adı', 2, 100);
        $this->hasCertificate = $hasCertificate;
    }

    public function getHallName(): string
    {
        return $this->hallName;
    }

    public function hasCertificate(): bool
    {
        return $this->hasCertificate;
    }

    public function getEventType(): string
    {
        return 'conference';
    }

    public function getTypeLabel(): string
    {
        return 'Konferans (' . $this->hallName . ')';
    }

    public function getSummary(): string
    {
        $certText = $this->hasCertificate ? 'Sertifikalı' : 'Sertifikasız';
        return parent::getSummary() . sprintf(' • Salon: %s (%s)', $this->hallName, $certText);
    }
}
