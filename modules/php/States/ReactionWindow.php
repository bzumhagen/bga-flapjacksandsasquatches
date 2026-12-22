<?php

declare(strict_types=1);

namespace Bga\Games\flapjacksandsasquatches\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\Games\flapjacksandsasquatches\Game;

/** Opponents may block the played card with a reaction card. */
class ReactionWindow extends GameState
{
    function __construct(protected Game $game)
    {
        parent::__construct(
            $game,
            id: 33,
            type: StateType::MULTIPLE_ACTIVE_PLAYER,
            name: "reactionWindow",
            description: clienttranslate(
                '${actplayer_name} plays ${card_name}${target_desc}. Other players may react',
            ),
            descriptionMyTurn: clienttranslate(
                '${actplayer_name} plays ${card_name}${target_desc}. ${you} may play a reaction card',
            ),
        );
    }

    function onEnteringState()
    {
        // Decision 2: in real time every opponent is prompted (those without
        // a matching card auto-pass on the client after a few seconds).
        $this->game->gamestate->setPlayersMultiactive(
            $this->game->getReactionWindowPlayers(),
            ResolveReaction::class,
            true,
        );
    }

    public function getArgs(): array
    {
        return $this->game->argReactionWindow();
    }

    #[PossibleAction]
    public function actPlayReaction(int $card_id, int $currentPlayerId)
    {
        $this->game->playReaction($currentPlayerId, $card_id);
    }

    #[PossibleAction]
    public function actPassReaction(int $currentPlayerId)
    {
        $this->game->passReaction($currentPlayerId);
    }

    /** Level 1: never react. */
    function zombie(int $playerId)
    {
        $this->actPassReaction($playerId);
    }
}
