<?php

namespace App\Printing;

use App\Models\KitchenSlip;

final class SlipPage
{
    public function html(KitchenSlip $slip, bool $copy = false): string
    {
        return view('print.slip', ['slip' => $slip, 'copy' => $copy])->render();
    }
}
