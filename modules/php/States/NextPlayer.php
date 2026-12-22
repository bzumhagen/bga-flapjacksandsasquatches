<?php

declare(strict_types=1);

namespace Bga\Games\flapjacksandsasquatches\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\Games\flapjacksandsasquatches\Game;

/** Activate the next player, passing over players who lose their turn. */
class NextPlayer extends GameState
{
    function __construct(protected Game $game)
    {
        parent::__construct($game, id: 70, type: StateType::GAME);
    }

    function onEnteringState()
    {
        $this->game->activateNextPlayer();
        return StartTurn::class;
    }
}
