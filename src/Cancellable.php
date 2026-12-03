<?php

declare(strict_types=1);

namespace Booking\Cancellation;

use DateTimeImmutable;

interface Cancellable {

	public function subjectType(): SubjectType;

	public function subjectId(): int;

	public function startsAt(): ?DateTimeImmutable;

	/**
	 * Total actually paid, in minor units. For split payments (prepayment + remainder) this is the sum of all paid parts.
	 */
	public function paidAmount(): int;
}
