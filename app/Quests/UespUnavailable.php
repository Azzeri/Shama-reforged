<?php

declare(strict_types=1);

namespace App\Quests;

use RuntimeException;

/**
 * UESP could not be reached or answered with an error.
 *
 * @author Mariusz Waloszczyk
 */
final class UespUnavailable extends RuntimeException {}
