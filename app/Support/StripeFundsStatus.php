<?php

namespace App\Support;

final class StripeFundsStatus
{
    public const UNKNOWN = 'unknown';

    public const INCOMING = 'incoming';

    public const AVAILABLE = 'available';

    public const REFUNDED = 'refunded';

    public const NOT_APPLICABLE = 'not_applicable';

    public const SUMMARY_NONE = 'none';

    public const SUMMARY_INCOMING = 'incoming';

    public const SUMMARY_PARTIAL = 'partial';

    public const SUMMARY_AVAILABLE = 'available';

    public const SUMMARY_NOT_APPLICABLE = 'not_applicable';

    /**
     * @param  list<string>  $legStatuses
     */
    public static function summarizeBookingLegs(array $legStatuses): string
    {
        $legStatuses = array_values(array_filter($legStatuses, static fn (string $s): bool => $s !== ''));
        if ($legStatuses === []) {
            return self::SUMMARY_NONE;
        }

        if (count(array_filter($legStatuses, static fn (string $s): bool => $s === self::NOT_APPLICABLE)) === count($legStatuses)) {
            return self::SUMMARY_NOT_APPLICABLE;
        }

        $relevant = array_values(array_filter(
            $legStatuses,
            static fn (string $s): bool => $s !== self::NOT_APPLICABLE
        ));

        if ($relevant === []) {
            return self::SUMMARY_NOT_APPLICABLE;
        }

        $hasIncoming = in_array(self::INCOMING, $relevant, true)
            || in_array(self::UNKNOWN, $relevant, true);
        $hasAvailable = in_array(self::AVAILABLE, $relevant, true);

        if ($hasIncoming && $hasAvailable) {
            return self::SUMMARY_PARTIAL;
        }

        if ($hasIncoming) {
            return self::SUMMARY_INCOMING;
        }

        if ($hasAvailable) {
            return self::SUMMARY_AVAILABLE;
        }

        return self::SUMMARY_NONE;
    }
}