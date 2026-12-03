<?php

declare(strict_types=1);

namespace Booking\Cancellation;

use JsonSerializable;

final readonly class Evaluation implements JsonSerializable {

	private function __construct(
		public bool $canCancel,
		public int $refundPercent,
		public int $refundAmount,
	) {
	}

	public static function denied(): self {
		return new self(false, 0, 0);
	}

	public static function allowed(int $paidAmount, int $refundPercent): self {
		// Rounded down: never refund more than the percent promises.
		return new self(true, $refundPercent, intdiv($paidAmount * $refundPercent, 100));
	}

	public function refundType(): RefundType {
		return match (true) {
			$this->refundAmount <= 0     => RefundType::NONE,
			$this->refundPercent === 100 => RefundType::FULL,
			default                      => RefundType::PARTIAL,
		};
	}

	/**
	 * @return array{can_cancel: bool, refund_type: string, refund_percent: int, refund_amount: int}
	 */
	public function jsonSerialize(): array {
		return [
			'can_cancel'     => $this->canCancel,
			'refund_type'    => $this->refundType()->value,
			'refund_percent' => $this->refundPercent,
			'refund_amount'  => $this->refundAmount,
		];
	}
}
