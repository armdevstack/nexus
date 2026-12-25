<?php

declare(strict_types=1);

namespace Nexus;

use RuntimeException;

/**
 * The parent of every exception Nexus throws. Each module has its own, named after the problem
 * and created through named constructors, such as `InvalidProject::notLaravel()`.
 */
abstract class NexusException extends RuntimeException {}
