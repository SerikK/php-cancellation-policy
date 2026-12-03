<?php

declare(strict_types=1);

namespace Booking\Cancellation\Tests;

use Booking\Cancellation\InvalidPolicy;
use Booking\Cancellation\PolicyRules;
use Booking\Cancellation\RefundTier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PolicyRulesTest extends TestCase {

	public function testFromArraySortsTiersAndRoundTrips(): void {
		$rules = PolicyRules::fromArray([
			'min_hours_before'         => 2,
			'free_cancel_hours_before' => 240,
			'tiers'                    => [
				['hours_before' => 72, 'percent' => 30],
				['hours_before' => 120, 'percent' => 50],
			],
		]);

		self::assertSame([120.0, 72.0], array_map(static fn(RefundTier $t) => $t->hoursBefore, $rules->tiers));
		self::assertEquals($rules, PolicyRules::fromArray($rules->toArray()));
	}

	/**
	 * @return iterable<string, array{array<string, mixed>, string}>
	 */
	public static function invalidPayloads(): iterable {
		yield 'negative min hours' => [['min_hours_before' => -1], 'min_hours_before must be >= 0'];
		yield 'string number' => [['min_hours_before' => '2'], 'min_hours_before must be a number'];
		yield 'bool as int' => [['refund_allowed' => 1], 'refund_allowed must be a boolean'];
		yield 'free window inside deadline' => [['min_hours_before' => 24, 'free_cancel_hours_before' => 12], 'free_cancel_hours_before cannot be less than min_hours_before'];
		yield 'percent above 100' => [['tiers' => [['hours_before' => 1, 'percent' => 101]]], 'Tier percent must be between 0 and 100'];
		yield 'fractional percent' => [['tiers' => [['hours_before' => 1, 'percent' => 50.5]]], 'percent must be an integer'];
		yield 'tier outside free window' => [['free_cancel_hours_before' => 48, 'tiers' => [['hours_before' => 72, 'percent' => 50]]], 'Tier hours_before must be below free_cancel_hours_before'];
		yield 'duplicate tiers' => [['tiers' => [['hours_before' => 24, 'percent' => 50], ['hours_before' => 24, 'percent' => 30]]], 'Tiers must have distinct hours_before'];
		yield 'refund grows closer to start' => [['tiers' => [['hours_before' => 72, 'percent' => 30], ['hours_before' => 24, 'percent' => 50]]], 'Refund percent cannot grow closer to the start'];
		yield 'tiers not a list' => [['tiers' => ['a' => 1]], 'tiers must be a list'];
	}

	/**
	 * @param array<string, mixed> $payload
	 */
	#[DataProvider('invalidPayloads')]
	public function testRejectsInvalidPayload(array $payload, string $message): void {
		$this->expectException(InvalidPolicy::class);
		$this->expectExceptionMessage($message);

		PolicyRules::fromArray($payload);
	}
}
