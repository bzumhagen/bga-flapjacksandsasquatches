<?php

declare(strict_types=1);

namespace Bga\Games\flapjacksandsasquatches\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\Games\flapjacksandsasquatches\Game;

/** Skip the chopping roll if the player has no tree or nothing to chop with. */
class PreChoppingRoll extends GameState
{
    function __construct(protected Game $game)
    {
        parent::__construct($game, id: 50, type: StateType::GAME);
    }

    function onEnteringState()
    {
        return $this->game->preChoppingRoll();
    }
}
