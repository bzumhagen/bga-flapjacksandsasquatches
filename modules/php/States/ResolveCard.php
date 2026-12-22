<?php

declare(strict_types=1);

namespace Bga\Games\flapjacksandsasquatches\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\Games\flapjacksandsasquatches\Game;

/** Apply the effect of the played card. */
class ResolveCard extends GameState
{
    function __construct(protected Game $game)
    {
        parent::__construct($game, id: 40, type: StateType::GAME);
    }

    function onEnteringState()
    {
        $next = $this->game->resolvePendingCard();
        $this->game->notifyPendingCardSettled();
        // Paul Bunyan and Switch Tags change scores outside a normal chop.
        return $this->game->checkForWinner() ?? $next;
    }
}
