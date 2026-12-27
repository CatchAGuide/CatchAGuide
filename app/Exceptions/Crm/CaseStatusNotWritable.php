<?php

namespace App\Exceptions\Crm;

use RuntimeException;

/**
 * A step the CRM can't write to the legacy record this way, for example Lost on a pending tour
 * booking (that goes through the guide's decline form, D21). The message is shown to the team;
 * CaseWorkflow::changeStatus() rolls the case back.
 */
class CaseStatusNotWritable extends RuntimeException
{
    public static function because(string $langKey, array $replace = []): self
    {
        return new self(__($langKey, $replace));
    }
}
