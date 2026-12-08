<?php
declare(strict_types=1);

/**
 * Sunum / Demo sırasında InnoDB ROLLBACK mekanizmasını canlı göstermek için özel istisna sınıfı.
 */
final class SimulatedRollbackException extends RuntimeException
{
}
