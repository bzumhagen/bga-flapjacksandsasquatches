<?php

declare(strict_types=1);

namespace Bga\Games\flapjacksandsasquatches\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\Games\flapjacksandsasquatches\Game;

/**
 * Sasquatch Sighting: every opponent rolls one die to keep their next turn.
 * There is no decision in the roll, so it happens automatically (U10).
 */
class SasquatchSighting extends GameState
{
    function __construct(protected Game $game)
    {
        parent::__construct($game, id: 41, type: StateType::GAME);
    }

    function onEnteringState()
    {
        $this->game->rollAllSaves();
        return PreChoppingRoll::class;
    }
}
