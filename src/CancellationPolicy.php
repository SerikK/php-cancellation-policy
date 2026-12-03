<?php

declare(strict_types=1);

namespace Booking\Cancellation;

use DateTimeImmutable;

final readonly class CancellationPolicy {

	public function __construct(public PolicyRules $rules) {
	}

	public function evaluate(Cancellable $subject, DateTimeImmutable $now): Evaluation {
		if (!$this->rules->cancellationAllowed) {
			return Evaluation::denied();
		}

		$startsAt = $subject->startsAt();
		$paid = $subject->paidAmount();

		if ($startsAt !== null && $now >= $startsAt) {
			return $this->rules->cancelAfterStartAllowed ? Evaluation::allowed($paid, 0) : Evaluation::denied();
		}

		$hoursBefore = $startsAt === null ? INF : ($startsAt->getTimestamp() - $now->getTimestamp()) / 3600;
		if ($hoursBefore < $this->rules->minHoursBefore) {
			return Evaluation::denied();
		}

		if (!$this->rules->refundAllowed || $paid <= 0) {
			return Evaluation::allowed($paid, 0);
		}

		return Evaluation::allowed($paid, $this->refundPercent($hoursBefore));
	}

	public function deadline(Cancellable $subject): ?DateTimeImmutable {
		$startsAt = $subject->startsAt();
		if ($startsAt === null || !$this->rules->cancellationAllowed) {
			return null;
		}

		return $startsAt->modify(sprintf('-%d seconds', (int)round($this->rules->minHoursBefore * 3600)));
	}

	private function refundPercent(float $hoursBefore): int {
		$free = $this->rules->freeCancelHoursBefore;
		if ($free === null || $hoursBefore >= $free) {
			return 100;
		}
		foreach ($this->rules->tiers as $tier) {
			if ($hoursBefore >= $tier->hoursBefore) {
				return $tier->percent;
			}
		}

		return 0;
	}
}
