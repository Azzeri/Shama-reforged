<?php

declare(strict_types=1);

namespace App\Quests;

use RuntimeException;

/**
 * A Quest Journal operation refused with a message meant for the user.
 *
 * @author Mariusz Waloszczyk
 */
final class StoreError extends RuntimeException {}
