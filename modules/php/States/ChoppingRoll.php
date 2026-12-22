<?php

declare(strict_types=1);

namespace Bga\Games\flapjacksandsasquatches\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\Games\flapjacksandsasquatches\Game;

/** The active player rolls their chopping dice. */
class ChoppingRoll extends GameState
{
    function __construct(protected Game $game)
    {
        parent::__construct(
            $game,
            id: 51,
            type: StateType::ACTIVE_PLAYER,
            name: "choppingRoll",
            description: clienttranslate(
                '${actplayer} must perform their chopping roll',
            ),
            descriptionMyTurn: clienttranslate(
                '${you} must perform your chopping roll',
            ),
        );
    }

    public function getArgs(): array
    {
        return $this->game->argChoppingRoll();
    }

    #[PossibleAction]
    public function actChopRoll(int $activePlayerId)
    {
        return $this->game->performChoppingRoll($activePlayerId);
    }

    /** The roll has no choice to make. */
    function zombie(int $playerId)
    {
        return $this->actChopRoll($playerId);
    }
}
