<?php

namespace FreePBX\modules\Googlecontacts;

use FreePBX\modules\Backup as Base;

class Backup extends Base\BackupBase
{
    public function runBackup($id, $transaction)
    {
        $this->addDependency('contactmanager');
        $settings = $this->FreePBX->Googlecontacts->settings();
        $this->addConfigs([
            'clientId' => $settings->clientId(),
            'domain' => $settings->domain(),
            'interval' => $settings->interval(),
            'smsOnMobile' => $settings->smsOnMobile(),
        ]);
    }
}
