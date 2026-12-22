<?php

declare(strict_types=1);

namespace Bga\Games\flapjacksandsasquatches\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\Games\flapjacksandsasquatches\Game;

/** Switch Tags: the active player picks one of their cut trees and one of the target's. */
class SelectTreesToSwitch extends GameState
{
    function __construct(protected Game $game)
    {
        parent::__construct(
            $game,
            id: 36,
            type: StateType::ACTIVE_PLAYER,
            name: "selectTreesToSwitch",
            description: clienttranslate(
                '${actplayer} must select which cut trees to switch for ${card_name}',
            ),
            descriptionMyTurn: clienttranslate(
                '${you} must select a tree from your cut pile to switch with a tree from your target\'s cut pile for ${card_name}',
            ),
        );
    }

    function onEnteringState(array $args)
    {
        // Both cut piles are checked when the card is played, so this is only
        // a safety net: without a tree on each side the card has no effect.
        if (count($args["my_trees"]) === 0 || count($args["target_trees"]) === 0) {
            $this->game->discardPendingCard();
            return PreChoppingRoll::class;
        }
    }

    public function getArgs(): array
    {
        return $this->game->argSelectTreesToSwitch();
    }

    #[PossibleAction]
    public function actSelectTreesToSwitch(
        int $my_cut_tree_id,
        int $target_cut_tree_id,
        int $activePlayerId,
    ) {
        return $this->game->selectTreesToSwitch(
            $activePlayerId,
            $my_cut_tree_id,
            $target_cut_tree_id,
        );
    }

    /** Level 1: switch a random pair of trees. */
    function zombie(int $playerId, array $args)
    {
        $mine = $this->getRandomZombieChoice($args["my_trees"]);
        $theirs = $this->getRandomZombieChoice($args["target_trees"]);
        return $this->actSelectTreesToSwitch(
            (int) $mine["cut_tree_id"],
            (int) $theirs["cut_tree_id"],
            $playerId,
        );
    }
}
