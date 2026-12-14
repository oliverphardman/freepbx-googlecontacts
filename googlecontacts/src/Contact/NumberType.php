<?php

namespace FreePBX\modules\Googlecontacts\Contact;

enum NumberType: string
{
    case Work = 'work';
    case Home = 'home';
    case Mobile = 'cell';
    case Other = 'other';
}
