<?php

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/** How the Technical Delegate confirmed a draw. */
enum AcknowledgedVia: string
{
    use HasValues;

    case Screen = 'screen';
    case OfflineImport = 'offline_import';
    case ManualEntry = 'manual_entry';
}
