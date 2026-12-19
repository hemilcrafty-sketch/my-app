<?php

namespace App\Http\Controllers\Payment;

enum SubscriptionType: string
{
    case STANDARD = 'standard';
    case CUSTOM = 'custom';
    case TOKENIZE = 'tokenize';
}
