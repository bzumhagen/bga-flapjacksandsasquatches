<?php

declare(strict_types=1);

namespace Bga\Games\flapjacksandsasquatches\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\Games\flapjacksandsasquatches\Game;

/** The active player picks the target player of the card they played. */
class SelectTarget extends GameState
{
    function __construct(protected Game $game)
    {
        parent::__construct(
            $game,
            id: 31,
            type: StateType::ACTIVE_PLAYER,
            name: "selectTarget",
            description: clienttranslate(
                '${actplayer} must select a target for ${card_name}',
            ),
            descriptionMyTurn: clienttranslate(
                '${you} must select a target for ${card_name}',
            ),
        );
    }

    public function getArgs(): array
    {
        return $this->game->argSelectTarget();
    }

    #[PossibleAction]
    public function actSelectTarget(int $target_id, int $activePlayerId)
    {
        return $this->game->selectTarget($activePlayerId, $target_id);
    }

    /** U2: take the card back into your hand. */
    #[PossibleAction]
    public function actCancelCard(int $activePlayerId)
    {
        return $this->game->cancelPendingCard($activePlayerId);
    }

    /** Level 1: target a random valid player. */
    function zombie(int $playerId, array $args)
    {
        return $this->actSelectTarget(
            $this->getRandomZombieChoice($args["valid_targets"]),
            $playerId,
        );
    }
}
