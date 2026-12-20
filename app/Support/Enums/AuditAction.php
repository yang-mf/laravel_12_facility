<?php

declare(strict_types=1);

namespace App\Support\Enums;

enum AuditAction: string
{
    case Submit = 'submit';
    case Approve = 'approve';
    case Reject = 'reject';
    case ForceOffShelf = 'force_off_shelf';
    case AutoResubmitOnEdit = 'auto_resubmit_on_edit';
}
