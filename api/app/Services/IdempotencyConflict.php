<?php

namespace App\Services;

use RuntimeException;

final class IdempotencyConflict extends RuntimeException {}
