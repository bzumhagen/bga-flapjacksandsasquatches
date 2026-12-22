<?php

declare(strict_types=1);

namespace Bga\Games\flapjacksandsasquatches\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\Games\flapjacksandsasquatches\Game;

/** Start of a turn: draw a tree card if needed, then a Jack card. */
class StartTurn extends GameState
{
    function __construct(protected Game $game)
    {
        parent::__construct($game, id: 10, type: StateType::GAME);
    }

    function onEnteringState()
    {
        $this->game->startTurn();
        return PlayerTurn::class;
    }
}
