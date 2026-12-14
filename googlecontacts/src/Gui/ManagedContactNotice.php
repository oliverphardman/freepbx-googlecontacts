<?php

namespace FreePBX\modules\Googlecontacts\Gui;

use FreePBX\modules\Googlecontacts\Account\AccountRepository;
use FreePBX\modules\Googlecontacts\Sync\EntryMap;

final class ManagedContactNotice
{
    public function __construct(
        private readonly EntryMap $entries,
        private readonly AccountRepository $accounts,
    ) {
    }

    public function render(array $request): string
    {
        if (($request['action'] ?? '') !== 'showentry') {
            return '';
        }
        $accountId = $this->entries->accountOf((int) ($request['entry'] ?? 0));
        $account = $accountId === null ? null : $this->accounts->find($accountId);
        if ($account === null) {
            return '';
        }
        $message = sprintf(
            _('This contact is managed by Google (%s). Changes made here will be overwritten.'),
            $account->email,
        );

        return '<div class="container-fluid"><div class="alert alert-warning">'
            . htmlspecialchars($message, ENT_QUOTES, 'UTF-8')
            . '</div></div>';
    }
}
