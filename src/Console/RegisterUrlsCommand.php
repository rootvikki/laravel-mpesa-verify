<?php

namespace Rootvikki\MpesaVerify\Console;

use Illuminate\Console\Command;
use Rootvikki\MpesaVerify\CallbackUrl;
use Rootvikki\MpesaVerify\DarajaClient;

class RegisterUrlsCommand extends Command
{
    protected $signature = 'mpesa:register-urls';

    protected $description = 'Register the C2B validation and confirmation URLs with Daraja';

    public function handle(DarajaClient $daraja): int
    {
        $daraja->registerC2bUrls(CallbackUrl::c2bValidation(), CallbackUrl::c2bConfirmation());
        $this->info('C2B URLs registered.');

        return self::SUCCESS;
    }
}
