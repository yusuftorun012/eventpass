<?php
declare(strict_types=1);

/**
 * Bölüm 5 & 6: Üst Sınıf (Base Class) — Kapsülleme, protected doğrulama ve InvalidArgumentException.
 * Özellikler private tutulur; alt sınıflar (WorkshopEvent, ConferenceEvent) yalnızca
 * protected doğrulama yardımcıları ve getter/setter üzerinden güvenli erişim sağlar.
 */
class Event
{
    private ?int $eventId;
    private int $venueId;
    private string $title;
    private string $description;
    private int $capacity;
    private int $remainingSeats;
    private float $ticketPrice;
    private DateTimeImmutable $startsAt;
    private DateTimeImmutable $endsAt;
    private string $status;

    public function __construct(
        int $venueId,
        string $title,
        string $description,
        int $capacity,
        int $remainingSeats,
        float $ticketPrice,
        string $startsAt,
        string $endsAt,
        string $status = 'OPEN',
        ?int $eventId = null
    ) {
        $this->eventId = $eventId;
        $this->venueId = $this->validatePositiveInt($venueId, 'Mekan seçimi geçersiz.');
        $this->setTitle($title);
        $this->setDescription($description);
        $this->capacity = $this->validateCapacity($capacity);
        $this->remainingSeats = $this->validateRemainingSeats($remainingSeats, $this->capacity);
        $this->setTicketPrice($ticketPrice);
        [$this->startsAt, $this->endsAt] = $this->validateDateRange($startsAt, $endsAt);
        $this->status = $this->validateStatus($status);
    }

    /**
     * Bölüm 6.3: Alt sınıfların da ortak kullanabileceği protected normalleştirme ve doğrulama metotları.
     */
    protected function normalizeRequiredText(string $value, string $fieldLabel, int $minLen = 2, int $maxLen = 160): string
    {
        $clean = trim($value);
        $len = mb_strlen($clean);
        if ($len < $minLen || $len > $maxLen) {
            throw new InvalidArgumentException(
                sprintf('%s %d ile %d karakter arasında olmalıdır.', $fieldLabel, $minLen, $maxLen)
            );
        }
        return $clean;
    }

    protected function validatePositiveInt(int $value, string $errorMessage): int
    {
        if ($value <= 0) {
            throw new InvalidArgumentException($errorMessage);
        }
        return $value;
    }

    protected function validateCapacity(int $capacity): int
    {
        if ($capacity < 1 || $capacity > 5000) {
            throw new InvalidArgumentException('Kontenjan 1 ile 5000 arasında olmalıdır.');
        }
        return $capacity;
    }

    protected function validateRemainingSeats(int $remaining, int $capacity): int
    {
        if ($remaining < 0 || $remaining > $capacity) {
            throw new InvalidArgumentException('Kalan koltuk sayısı 0 ile toplam kontenjan arasında olmalıdır.');
        }
        return $remaining;
    }

    /**
     * @return array{0: DateTimeImmutable, 1: DateTimeImmutable}
     */
    protected function validateDateRange(string $startsAt, string $endsAt): array
    {
        try {
            $start = new DateTimeImmutable($startsAt);
            $end = new DateTimeImmutable($endsAt);
        } catch (Exception) {
            throw new InvalidArgumentException('Başlangıç veya bitiş tarihi geçersiz biçimde.');
        }

        if ($end <= $start) {
            throw new InvalidArgumentException('Bitiş zamanı başlangıç zamanından sonra olmalıdır.');
        }

        return [$start, $end];
    }

    protected function validateStatus(string $status): string
    {
        if (!in_array($status, ['OPEN', 'ALMOST_FULL', 'SOLD_OUT'], true)) {
            throw new InvalidArgumentException('Etkinlik durumu geçersiz.');
        }
        return $status;
    }

    public function setTitle(string $title): void
    {
        $this->title = $this->normalizeRequiredText($title, 'Etkinlik başlığı', 4, 160);
    }

    public function setDescription(string $description): void
    {
        $this->description = $this->normalizeRequiredText($description, 'Etkinlik açıklaması', 10, 2000);
    }

    public function setTicketPrice(float $ticketPrice): void
    {
        if ($ticketPrice < 0.0 || $ticketPrice > 50000.0) {
            throw new InvalidArgumentException('Bilet ücreti 0 ile 50.000 TL arasında olmalıdır.');
        }
        $this->ticketPrice = round($ticketPrice, 2);
    }

    public function getEventId(): ?int
    {
        return $this->eventId;
    }

    public function getVenueId(): int
    {
        return $this->venueId;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function getCapacity(): int
    {
        return $this->capacity;
    }

    public function getRemainingSeats(): int
    {
        return $this->remainingSeats;
    }

    public function getBookedSeats(): int
    {
        return $this->capacity - $this->remainingSeats;
    }

    public function getOccupancyPercent(): float
    {
        return round(($this->getBookedSeats() / $this->capacity) * 100, 1);
    }

    public function getTicketPrice(): float
    {
        return $this->ticketPrice;
    }

    public function getStartsAtSql(): string
    {
        return $this->startsAt->format('Y-m-d H:i:s');
    }

    public function getEndsAtSql(): string
    {
        return $this->endsAt->format('Y-m-d H:i:s');
    }

    public function getDurationMinutes(): int
    {
        return (int) (($this->endsAt->getTimestamp() - $this->startsAt->getTimestamp()) / 60);
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function isSoldOut(): bool
    {
        return $this->remainingSeats <= 0;
    }

    public function getEventType(): string
    {
        return 'event';
    }

    public function getTypeLabel(): string
    {
        return 'Genel Etkinlik';
    }

    public function getSummary(): string
    {
        return sprintf(
            '%s • %d/%d koltuk dolu (%s dk)',
            $this->title,
            $this->getBookedSeats(),
            $this->capacity,
            $this->getDurationMinutes()
        );
    }
}
