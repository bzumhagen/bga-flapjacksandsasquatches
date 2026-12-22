<?php

declare(strict_types=1);

namespace Bga\Games\flapjacksandsasquatches\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\Games\flapjacksandsasquatches\Game;

/**
 * Steal Equipment / Lure Help when the target has more than one card to take
 * (U9): the active player picks which one.
 */
class ChooseCardToTake extends GameState
{
    function __construct(protected Game $game)
    {
        parent::__construct(
            $game,
            id: 44,
            type: StateType::ACTIVE_PLAYER,
            name: "chooseCardToTake",
            description: clienttranslate(
                '${actplayer} must choose which card to take from ${target_name}',
            ),
            descriptionMyTurn: clienttranslate(
                '${you} must choose which card to take from ${target_name}',
            ),
        );
    }

    public function getArgs(): array
    {
        return $this->game->argChooseCardToTake();
    }

    #[PossibleAction]
    public function actChooseCardToTake(int $card_id)
    {
        return $this->game->chooseCardToTake($card_id);
    }

    /** Level 1: take a random card. */
    function zombie(int $playerId, array $args)
    {
        return $this->actChooseCardToTake(
            $this->getRandomZombieChoice(array_column($args["cards"], "card_id")),
        );
    }
}
