<?php

namespace App\Domain\Randomness;

use RuntimeException;

/** The beacon could not be reached or gave no valid round, so no draw can be made. */
class BeaconUnavailable extends RuntimeException {}
