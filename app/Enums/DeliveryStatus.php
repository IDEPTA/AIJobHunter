<?php

namespace App\Enums;

/** Состояние доставки подборки или отдельного сообщения в Telegram. */
enum DeliveryStatus: string
{
    case Pending = 'pending';
    case Sending = 'sending';
    case Sent = 'sent';
    case Failed = 'failed';
    case Unknown = 'unknown';
}
