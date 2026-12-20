<?php

declare(strict_types=1);

namespace App\Support\Enums;

enum LeadEventType: string
{
    case ViewProduct = 'view_product';
    case OpenContact = 'open_contact';
    case CopyPhone = 'copy_phone';
    case MakeCall = 'make_call';
    case OpenNav = 'open_nav';
    case ClickAddCartPrompt = 'click_add_cart_prompt';
}
