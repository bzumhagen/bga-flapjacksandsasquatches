<?php

declare(strict_types=1);

namespace Bga\Games\flapjacksandsasquatches\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\Games\flapjacksandsasquatches\Game;

/** After the reaction window: discard the card if blocked, otherwise resolve it. */
class ResolveReaction extends GameState
{
    function __construct(protected Game $game)
    {
        parent::__construct($game, id: 34, type: StateType::GAME);
    }

    function onEnteringState()
    {
        return $this->game->resolveReaction();
    }
}
