<?php

declare(strict_types=1);

namespace Booking\Cancellation;

final readonly class RefundTier {

	public function __construct(
		public float $hoursBefore,
		public int $percent,
	) {
		if ($hoursBefore < 0) {
			throw new InvalidPolicy('Tier hours_before must be >= 0');
		}
		if ($percent < 0 || $percent > 100) {
			throw new InvalidPolicy('Tier percent must be between 0 and 100');
		}
	}
}
