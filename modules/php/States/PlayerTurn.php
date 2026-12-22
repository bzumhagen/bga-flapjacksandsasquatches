<?php

declare(strict_types=1);

namespace Bga\Games\flapjacksandsasquatches\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\Games\flapjacksandsasquatches\Game;

/** The active player plays or discards one card. */
class PlayerTurn extends GameState
{
    function __construct(protected Game $game)
    {
        parent::__construct(
            $game,
            id: 30,
            type: StateType::ACTIVE_PLAYER,
            name: "playerTurn",
            description: clienttranslate(
                '${actplayer} must play a card or discard',
            ),
            descriptionMyTurn: clienttranslate(
                '${you} must play a card or discard',
            ),
        );
    }

    public function getArgs(): array
    {
        return $this->game->argPlayerTurn();
    }

    #[PossibleAction]
    public function actPlayCard(int $card_id, int $activePlayerId)
    {
        return $this->game->playCard($activePlayerId, $card_id);
    }

    #[PossibleAction]
    public function actDiscardCard(int $card_id, int $activePlayerId)
    {
        return $this->game->discardCard($activePlayerId, $card_id);
    }

    /** Level 1: play a random playable card, else discard a random card. */
    function zombie(int $playerId)
    {
        $playable = $this->game->getPlayableCardIds($playerId);
        if (count($playable) > 0) {
            return $this->actPlayCard(
                $this->getRandomZombieChoice($playable),
                $playerId,
            );
        }

        $hand = $this->game->getHandCardIds($playerId);
        if (count($hand) > 0) {
            return $this->actDiscardCard(
                $this->getRandomZombieChoice($hand),
                $playerId,
            );
        }

        return PreChoppingRoll::class;
    }
}
