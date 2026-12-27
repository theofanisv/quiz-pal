<?php

use App\Actions\Game\SetPlayerReady;
use App\Events\RoomUpdated;
use App\Models\Player;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;

/**
 * Publish to a stand-in for the Reverb server, which accepts one event and keeps the request.
 */
function fakeReverb(): MockHandler
{
    $reverb = new MockHandler([new Response(200, [], '{}')]);

    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb' => [
            'driver' => 'reverb',
            'key' => 'test-key',
            'secret' => 'test-secret',
            'app_id' => '1',
            'options' => ['host' => '127.0.0.1', 'port' => 1, 'scheme' => 'http', 'useTLS' => false],
            'client_options' => ['handler' => HandlerStack::create($reverb)],
        ],
    ]);

    return $reverb;
}

/**
 * @return array<string, mixed>|null
 */
function eventReceivedBy(MockHandler $reverb): ?array
{
    return json_decode((string) $reverb->getLastRequest()?->getBody(), true);
}

it('tells the whole room when a player clicks before their live connection is open', function () {
    $player = Player::factory()->create();
    $reverb = fakeReverb();
    request()->headers->set('X-Socket-ID', 'undefined');

    app(SetPlayerReady::class)->handle($player, true);

    expect(eventReceivedBy($reverb))
        ->toMatchArray(['name' => RoomUpdated::class, 'channel' => 'presence-room.'.$player->room->code])
        ->not->toHaveKey('socket_id');
});

it('leaves out the player who clicked once their live connection is open', function () {
    $player = Player::factory()->create();
    $reverb = fakeReverb();
    request()->headers->set('X-Socket-ID', '1234.5678');

    app(SetPlayerReady::class)->handle($player, true);

    expect(eventReceivedBy($reverb))->toHaveKey('socket_id', '1234.5678');
});
