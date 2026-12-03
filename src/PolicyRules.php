<?php

declare(strict_types=1);

namespace Booking\Cancellation;

final readonly class PolicyRules {

	/** @var list<RefundTier> sorted by hoursBefore, largest first */
	public array $tiers;

	/**
	 * @param list<RefundTier> $tiers
	 */
	public function __construct(
		public bool $cancellationAllowed = true,
		public float $minHoursBefore = 0.0,
		public bool $cancelAfterStartAllowed = false,
		public bool $refundAllowed = true,
		public ?float $freeCancelHoursBefore = null,
		array $tiers = [],
	) {
		if ($minHoursBefore < 0) {
			throw new InvalidPolicy('min_hours_before must be >= 0');
		}
		if ($freeCancelHoursBefore !== null && $freeCancelHoursBefore < $minHoursBefore) {
			throw new InvalidPolicy('free_cancel_hours_before cannot be less than min_hours_before');
		}

		usort($tiers, static fn(RefundTier $a, RefundTier $b) => $b->hoursBefore <=> $a->hoursBefore);
		foreach ($tiers as $tier) {
			if ($freeCancelHoursBefore !== null && $tier->hoursBefore >= $freeCancelHoursBefore) {
				throw new InvalidPolicy('Tier hours_before must be below free_cancel_hours_before');
			}
		}
		for ($i = 1, $n = count($tiers); $i < $n; $i++) {
			if ($tiers[$i]->hoursBefore === $tiers[$i - 1]->hoursBefore) {
				throw new InvalidPolicy('Tiers must have distinct hours_before');
			}
			if ($tiers[$i]->percent > $tiers[$i - 1]->percent) {
				throw new InvalidPolicy('Refund percent cannot grow closer to the start');
			}
		}
		$this->tiers = $tiers;
	}

	/**
	 * Builds rules from an API/DB payload, e.g. {"min_hours_before": 1, "tiers": [{"hours_before": 72, "percent": 30}]}.
	 *
	 * @param array<string, mixed> $raw
	 */
	public static function fromArray(array $raw): self {
		$tiers = [];
		foreach (self::readList($raw, 'tiers') as $row) {
			if (!is_array($row)) {
				throw new InvalidPolicy('Each tier must be an object');
			}
			$tiers[] = new RefundTier(self::readFloat($row, 'hours_before') ?? 0.0, self::readInt($row, 'percent'));
		}

		return new self(
			cancellationAllowed: self::readBool($raw, 'cancellation_allowed', true),
			minHoursBefore: self::readFloat($raw, 'min_hours_before') ?? 0.0,
			cancelAfterStartAllowed: self::readBool($raw, 'cancel_after_start_allowed', false),
			refundAllowed: self::readBool($raw, 'refund_allowed', true),
			freeCancelHoursBefore: self::readFloat($raw, 'free_cancel_hours_before'),
			tiers: $tiers,
		);
	}

	/**
	 * @return array{
	 *   cancellation_allowed: bool,
	 *   min_hours_before: float,
	 *   cancel_after_start_allowed: bool,
	 *   refund_allowed: bool,
	 *   free_cancel_hours_before: float|null,
	 *   tiers: list<array{hours_before: float, percent: int}>
	 * }
	 */
	public function toArray(): array {
		return [
			'cancellation_allowed'       => $this->cancellationAllowed,
			'min_hours_before'           => $this->minHoursBefore,
			'cancel_after_start_allowed' => $this->cancelAfterStartAllowed,
			'refund_allowed'             => $this->refundAllowed,
			'free_cancel_hours_before'   => $this->freeCancelHoursBefore,
			'tiers'                      => array_map(
				static fn(RefundTier $t) => ['hours_before' => $t->hoursBefore, 'percent' => $t->percent],
				$this->tiers,
			),
		];
	}

	/**
	 * @param array<mixed> $raw
	 */
	private static function readBool(array $raw, string $key, bool $default): bool {
		if (!isset($raw[$key])) {
			return $default;
		}
		if (!is_bool($raw[$key])) {
			throw new InvalidPolicy("{$key} must be a boolean");
		}

		return $raw[$key];
	}

	/**
	 * @param array<mixed> $raw
	 */
	private static function readFloat(array $raw, string $key): ?float {
		if (!isset($raw[$key])) {
			return null;
		}
		if (!is_int($raw[$key]) && !is_float($raw[$key])) {
			throw new InvalidPolicy("{$key} must be a number");
		}

		return (float)$raw[$key];
	}

	/**
	 * @param array<mixed> $raw
	 */
	private static function readInt(array $raw, string $key): int {
		if (!isset($raw[$key]) || !is_int($raw[$key])) {
			throw new InvalidPolicy("{$key} must be an integer");
		}

		return $raw[$key];
	}

	/**
	 * @param array<mixed> $raw
	 * @return list<mixed>
	 */
	private static function readList(array $raw, string $key): array {
		if (!isset($raw[$key])) {
			return [];
		}
		if (!is_array($raw[$key]) || !array_is_list($raw[$key])) {
			throw new InvalidPolicy("{$key} must be a list");
		}

		return $raw[$key];
	}
}
