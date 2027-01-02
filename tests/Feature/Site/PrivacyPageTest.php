<?php

it('tells people about WhatsApp, members and how long both are kept', function () {
    readyClub();
    $this->get(route('privacy'))->assertOk()
        ->assertSee('WhatsApp')->assertSee('Meta')
        ->assertSee('a code the club gives them')->assertDontSee('SMS')
        ->assertSee('STOP')
        ->assertSee('Members')->assertSee('keeps you signed in')->assertSee('90 days')
        ->assertDontSee('sell or share');
});
