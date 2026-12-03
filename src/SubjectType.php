<?php

declare(strict_types=1);

namespace Booking\Cancellation;

enum SubjectType: string {

	case EVENT = 'event';
	case VENUE_HALL = 'venue_hall';
}
