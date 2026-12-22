<?php

declare(strict_types=1);

namespace Bga\Games\flapjacksandsasquatches\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\Games\flapjacksandsasquatches\Game;

/** Sasquatch Mating Season: the active player may take the target's tree. */
class ChooseTakeTree extends GameState
{
    function __construct(protected Game $game)
    {
        parent::__construct(
            $game,
            id: 43,
            type: StateType::ACTIVE_PLAYER,
            name: "chooseTakeTree",
            description: clienttranslate(
                '${actplayer} may take ${target_name}\'s ${their_tree}',
            ),
            descriptionMyTurn: clienttranslate(
                '${you} may take ${target_name}\'s ${their_tree}${my_tree}',
            ),
        );
    }

    public function getArgs(): array
    {
        return $this->game->argChooseTakeTree();
    }

    #[PossibleAction]
    public function actChooseTakeTree(bool $take_tree, int $activePlayerId)
    {
        return $this->game->chooseTakeTree($activePlayerId, $take_tree);
    }

    /** Level 1: take or leave the tree at random. */
    function zombie(int $playerId)
    {
        return $this->actChooseTakeTree(
            $this->getRandomZombieChoice([true, false]),
            $playerId,
        );
    }
}
