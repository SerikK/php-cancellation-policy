<?php

declare(strict_types=1);

namespace Booking\Cancellation\Tests;

use Booking\Cancellation\PolicyRepository;
use Booking\Cancellation\PolicyResolver;
use Booking\Cancellation\PolicyRules;
use Booking\Cancellation\SubjectType;
use PHPUnit\Framework\TestCase;

final class PolicyResolverTest extends TestCase {

	public function testOverrideWinsAndDefaultIsTheFallback(): void {
		$override = new PolicyRules(minHoursBefore: 24);
		$repository = new class($override) implements PolicyRepository {

			public int $calls = 0;

			public function __construct(private readonly PolicyRules $override) {
			}

			public function findFor(SubjectType $type, int $subjectId): ?PolicyRules {
				$this->calls++;

				return $subjectId === 7 ? $this->override : null;
			}
		};
		$resolver = new PolicyResolver($repository);

		$custom = $resolver->for(CancellationPolicyTest::subject(SubjectType::VENUE_HALL, paid: 0, id: 7));
		$default = $resolver->for(CancellationPolicyTest::subject(SubjectType::VENUE_HALL, paid: 0, id: 8));
		$resolver->for(CancellationPolicyTest::subject(SubjectType::VENUE_HALL, paid: 0, id: 8));

		self::assertSame($override, $custom->rules);
		self::assertEquals(PolicyResolver::platformDefault(SubjectType::VENUE_HALL), $default->rules);
		self::assertSame(2, $repository->calls, 'a missing override is cached too');
	}
}
