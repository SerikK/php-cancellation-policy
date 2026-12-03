<?php

declare(strict_types=1);

namespace Booking\Cancellation;

interface PolicyRepository {

	/**
	 * Per-subject override set by the organizer, or null when none is configured.
	 */
	public function findFor(SubjectType $type, int $subjectId): ?PolicyRules;
}
