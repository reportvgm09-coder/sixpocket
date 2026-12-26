<?php

it('tells people about WhatsApp, members and how long both are kept', function () {
    readyClub();
    $this->get(route('privacy'))->assertOk()
        ->assertSee('WhatsApp')->assertSee('Meta')
        ->assertSee('by SMS')->assertDontSee('login code there')
        ->assertSee('STOP')
        ->assertSee('Members')->assertSee('keeps you signed in')->assertSee('90 days')
        ->assertSee('cleared after a day')
        ->assertDontSee('sell or share');
});
