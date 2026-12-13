<?php

namespace App\Filament\Pages\Auth;

use Filament\Auth\Pages\Login as BaseLogin;
use Filament\Schemas\Components\Component;

/**
 * Panel girişi: "Beni hatırla" varsayılan işaretli. Çerez süresi config/auth.php'de
 * (6 ay); oturum süresi dolsa bile çerez kullanıcıyı sessizce yeniden içeri alır.
 */
class Login extends BaseLogin
{
    protected function getRememberFormComponent(): Component
    {
        return parent::getRememberFormComponent()->default(true);
    }
}
