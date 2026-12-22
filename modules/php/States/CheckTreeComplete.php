<?php

declare(strict_types=1);

namespace Bga\Games\flapjacksandsasquatches\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\Games\flapjacksandsasquatches\Game;

/** Score the active tree if it is fully chopped, and end the game on a win. */
class CheckTreeComplete extends GameState
{
    function __construct(protected Game $game)
    {
        parent::__construct(
            $game,
            id: 60,
            type: StateType::GAME,
            updateGameProgression: true,
        );
    }

    function onEnteringState()
    {
        return $this->game->checkTreeComplete();
    }
}
