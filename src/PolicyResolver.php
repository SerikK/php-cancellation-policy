<?php

declare(strict_types=1);

namespace Booking\Cancellation;

final class PolicyResolver {

	/** @var array<string, PolicyRules|null> */
	private array $cache = [];

	public function __construct(private readonly PolicyRepository $repository) {
	}

	public function for(Cancellable $subject): CancellationPolicy {
		$key = $subject->subjectType()->value . ':' . $subject->subjectId();
		if (!array_key_exists($key, $this->cache)) {
			$this->cache[$key] = $this->repository->findFor($subject->subjectType(), $subject->subjectId());
		}

		return new CancellationPolicy($this->cache[$key] ?? self::platformDefault($subject->subjectType()));
	}

	public static function platformDefault(SubjectType $type): PolicyRules {
		return match ($type) {
			SubjectType::EVENT      => new PolicyRules(
				freeCancelHoursBefore: 240,
				tiers: [new RefundTier(120, 50), new RefundTier(72, 30)],
			),
			SubjectType::VENUE_HALL => new PolicyRules(minHoursBefore: 1),
		};
	}
}
