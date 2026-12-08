<?php
declare(strict_types=1);

require_once __DIR__ . '/Event.php';

/**
 * Bölüm 6.2: Kalıtım (Inheritance) — Gerçek "is-a" ilişkisi: WorkshopEvent bir Event'tır.
 * parent::__construct() çağırır, üst sınıftaki protected doğrulamayı kullanır ve getSummary()'i override eder.
 */
final class WorkshopEvent extends Event
{
    private string $instructor;
    private string $skillLevel;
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
        string $instructor,
        string $skillLevel,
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

        $this->instructor = $this->normalizeRequiredText($instructor, 'Eğitmen adı', 3, 120);
        if (!in_array($skillLevel, ['Beginner', 'Intermediate', 'Advanced'], true)) {
            throw new InvalidArgumentException('Atölye seviyesi Beginner, Intermediate veya Advanced olmalıdır.');
        }
        $this->skillLevel = $skillLevel;
        $this->hasCertificate = $hasCertificate;
    }

    public function getInstructor(): string
    {
        return $this->instructor;
    }

    public function getSkillLevel(): string
    {
        return $this->skillLevel;
    }

    public function hasCertificate(): bool
    {
        return $this->hasCertificate;
    }

    public function getEventType(): string
    {
        return 'workshop';
    }

    public function getTypeLabel(): string
    {
        return 'Uygulamalı Atölye (' . $this->skillLevel . ')';
    }

    public function getSummary(): string
    {
        return parent::getSummary() . sprintf(' • Eğitmen: %s', $this->instructor);
    }
}
