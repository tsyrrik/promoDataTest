<?php

namespace App\Enums;

enum ProcessStatusId: int
{
    case Started = 1;
    case Completed = 2;
    case Failed = 3;
}
