<?php

namespace App\Console\Commands;

use App\Sms\Sms;
use App\Sms\SmsFailed;
use App\Support\IndianMobile;
use Illuminate\Console\Command;

class SmsTestCommand extends Command
{
    protected $signature = 'sms:test {number : a mobile number of your own}';

    protected $description = 'Send a test login text to your own number';

    public function handle(Sms $sms): int
    {
        if (! $phone = IndianMobile::normalize($this->argument('number'))) {
            $this->error('Enter a 10-digit mobile number.');

            return self::FAILURE;
        }
        if (! $sms->ready()) {
            $this->error('Set SMS_API_KEY, SMS_SENDER_ID and SMS_MESSAGE_ID in .env on the website first.');

            return self::FAILURE;
        }

        try {
            $sms->sendCode($phone, '123456');
        } catch (SmsFailed $e) {
            $this->error($e->reason);

            return self::FAILURE;
        }
        $this->info('Sent. The text should arrive within a minute, with the code 123456. It signs nobody in.');

        return self::SUCCESS;
    }
}
