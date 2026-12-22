<?php

declare(strict_types=1);

namespace Bga\Games\flapjacksandsasquatches\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\Games\flapjacksandsasquatches\Game;

/** Open a reaction window if an opponent holds a card that can block the played card. */
class CheckReaction extends GameState
{
    function __construct(protected Game $game)
    {
        parent::__construct($game, id: 32, type: StateType::GAME);
    }

    function onEnteringState()
    {
        return $this->game->checkReaction();
    }
}
