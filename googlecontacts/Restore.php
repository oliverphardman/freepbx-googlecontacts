<?php

namespace FreePBX\modules\Googlecontacts;

use FreePBX\modules\Backup as Base;

class Restore extends Base\RestoreBase
{
    public function runRestore()
    {
        $configs = $this->getConfigs();
        $module = $this->FreePBX->Googlecontacts;
        $module->settings()->save(
            $configs['clientId'] ?? '',
            '',
            $configs['domain'] ?? '',
            $configs['interval'] ?? 60,
            $configs['smsOnMobile'] ?? true,
        );
        $module->scheduleSync();
    }
}
