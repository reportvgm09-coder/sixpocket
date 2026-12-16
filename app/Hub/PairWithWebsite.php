<?php

namespace App\Hub;

/**
 * First run on the club PC: pair with the website using the owner's code,
 * then download the club.
 */
final class PairWithWebsite
{
    public function __construct(private HubTransport $transport, private FullRefresh $refresh) {}

    /**
     * @throws HubRefused the website said no, with its reason
     * @throws HubUnreachable
     */
    public function handle(string $website, string $code, string $pcName): void
    {
        $state = HubState::load();
        $state->website = rtrim(trim($website), '/');
        $state->save();

        $answer = $this->transport->send('POST', 'api/hub/pair', [
            'code' => $code,
            'name' => $pcName,
            'app_version' => (string) config('sixpocket.hub.app_version'),
        ]);

        $state->setToken((string) $answer['token']);
        $state->clubId = (int) $answer['club']['id'];
        $state->cursor = 0;
        $state->replaced = false;
        $state->stopped = null;
        $state->updateNeeded = false;
        $state->lastContactAt = now()->toImmutable();
        $state->save();

        $this->refresh->run(now());
    }
}
