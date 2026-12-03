<?php

declare(strict_types=1);

namespace Booking\Cancellation;

enum RefundType: string {

	case NONE = 'none';
	case PARTIAL = 'partial';
	case FULL = 'full';
}
