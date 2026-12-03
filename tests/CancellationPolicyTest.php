<?php

declare(strict_types=1);

namespace Booking\Cancellation\Tests;

use Booking\Cancellation\Cancellable;
use Booking\Cancellation\CancellationPolicy;
use Booking\Cancellation\PolicyResolver;
use Booking\Cancellation\PolicyRules;
use Booking\Cancellation\RefundTier;
use Booking\Cancellation\RefundType;
use Booking\Cancellation\SubjectType;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CancellationPolicyTest extends TestCase {

	private const string START = '2026-12-20 19:00:00';

	/**
	 * @return iterable<string, array{string, bool, int, int}>
	 */
	public static function eventDefaultSchedule(): iterable {
		yield '12 days before: full refund' => ['-12 days', true, 100, 10_000];
		yield 'exactly 10 days before: full refund' => ['-10 days', true, 100, 10_000];
		yield '7 days before: 50%' => ['-7 days', true, 50, 5_000];
		yield '4 days before: 30%' => ['-4 days', true, 30, 3_000];
		yield '2 days before: cancel without refund' => ['-2 days', true, 0, 0];
		yield 'after start: cannot cancel' => ['+1 hour', false, 0, 0];
	}

	#[DataProvider('eventDefaultSchedule')]
	public function testEventDefaultSchedule(string $nowOffset, bool $canCancel, int $percent, int $amount): void {
		$policy = new CancellationPolicy(PolicyResolver::platformDefault(SubjectType::EVENT));
		$ticket = self::subject(SubjectType::EVENT, paid: 10_000);

		$result = $policy->evaluate($ticket, self::at($nowOffset));

		self::assertSame($canCancel, $result->canCancel);
		self::assertSame($percent, $result->refundPercent);
		self::assertSame($amount, $result->refundAmount);
	}

	public function testHallBookingClosesOneHourBeforeStart(): void {
		$policy = new CancellationPolicy(PolicyResolver::platformDefault(SubjectType::VENUE_HALL));
		$booking = self::subject(SubjectType::VENUE_HALL, paid: 45_000);

		self::assertSame(RefundType::FULL, $policy->evaluate($booking, self::at('-61 minutes'))->refundType());
		self::assertFalse($policy->evaluate($booking, self::at('-59 minutes'))->canCancel);
		self::assertEquals(new DateTimeImmutable('2026-12-20 18:00:00'), $policy->deadline($booking));
	}

	public function testRefundIsRoundedDown(): void {
		$policy = new CancellationPolicy(new PolicyRules(freeCancelHoursBefore: 48, tiers: [new RefundTier(24, 33)]));

		$result = $policy->evaluate(self::subject(SubjectType::EVENT, paid: 1_001), self::at('-30 hours'));

		self::assertSame(330, $result->refundAmount);
		self::assertSame(RefundType::PARTIAL, $result->refundType());
	}

	public function testRefundDisabledStillAllowsCancel(): void {
		$policy = new CancellationPolicy(new PolicyRules(refundAllowed: false));

		$result = $policy->evaluate(self::subject(SubjectType::EVENT, paid: 5_000), self::at('-30 days'));

		self::assertTrue($result->canCancel);
		self::assertSame(RefundType::NONE, $result->refundType());
	}

	public function testCancelAfterStartWhenAllowed(): void {
		$policy = new CancellationPolicy(new PolicyRules(cancelAfterStartAllowed: true));

		$result = $policy->evaluate(self::subject(SubjectType::VENUE_HALL, paid: 5_000), self::at('+10 minutes'));

		self::assertTrue($result->canCancel);
		self::assertSame(0, $result->refundAmount);
	}

	public function testSubjectWithoutStartTimeIsRefundedInFull(): void {
		$policy = new CancellationPolicy(PolicyResolver::platformDefault(SubjectType::EVENT));

		$result = $policy->evaluate(self::subject(SubjectType::EVENT, paid: 2_000, startsAt: null), self::at('+0 hours'));

		self::assertSame(2_000, $result->refundAmount);
		self::assertNull($policy->deadline(self::subject(SubjectType::EVENT, paid: 0, startsAt: null)));
	}

	public function testJsonShape(): void {
		$policy = new CancellationPolicy(PolicyResolver::platformDefault(SubjectType::EVENT));

		$json = json_encode($policy->evaluate(self::subject(SubjectType::EVENT, paid: 10_000), self::at('-7 days')));

		self::assertSame('{"can_cancel":true,"refund_type":"partial","refund_percent":50,"refund_amount":5000}', $json);
	}

	public static function subject(SubjectType $type, int $paid, ?string $startsAt = self::START, int $id = 1): Cancellable {
		return new readonly class($type, $id, $startsAt === null ? null : new DateTimeImmutable($startsAt), $paid) implements Cancellable {

			public function __construct(
				private SubjectType $type,
				private int $id,
				private ?DateTimeImmutable $startsAt,
				private int $paid,
			) {
			}

			public function subjectType(): SubjectType {
				return $this->type;
			}

			public function subjectId(): int {
				return $this->id;
			}

			public function startsAt(): ?DateTimeImmutable {
				return $this->startsAt;
			}

			public function paidAmount(): int {
				return $this->paid;
			}
		};
	}

	private static function at(string $offsetFromStart): DateTimeImmutable {
		return new DateTimeImmutable(self::START)->modify($offsetFromStart);
	}
}
