<?php

declare(strict_types=1);

namespace Bga\Games\flapjacksandsasquatches\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\Games\flapjacksandsasquatches\Game;

/** Sasquatch Sighting: every opponent rolls one die to keep their next turn. */
class SasquatchSighting extends GameState
{
    function __construct(protected Game $game)
    {
        parent::__construct(
            $game,
            id: 41,
            type: StateType::MULTIPLE_ACTIVE_PLAYER,
            name: "sasquatchSighting",
            description: clienttranslate(
                "Other players must roll to avoid the Sasquatch",
            ),
            descriptionMyTurn: clienttranslate(
                '${you} must roll to avoid the Sasquatch',
            ),
        );
    }

    function onEnteringState()
    {
        $this->game->gamestate->setPlayersMultiactive(
            $this->game->getOpponentIds(
                (int) $this->game->getActivePlayerId(),
            ),
            PreChoppingRoll::class,
            true,
        );
    }

    #[PossibleAction]
    public function actRollSave(int $currentPlayerId)
    {
        $this->game->rollSave($currentPlayerId);
    }

    /** The roll has no choice to make. */
    function zombie(int $playerId)
    {
        $this->actRollSave($playerId);
    }
}
