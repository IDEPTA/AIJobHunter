<?php

namespace App\Enums;

/** Состояние обработки отклика на вакансию. */
enum ApplicationStatus: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Sent = 'sent';
    case Failed = 'failed';
    case RequiresAction = 'requires_action';
}
