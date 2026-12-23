<?php
/**
 *------
 * BGA framework: © Gregory Isabelli <gisabelli@boardgamearena.com> & Emmanuel Colin <ecolin@boardgamearena.com>
 * FlapjacksAndSasquatches implementation : © Benjamin Zumhagen bzumhagen@gmail.com
 *
 * This code has been produced on the BGA studio platform for use on http://boardgamearena.com.
 * See http://en.boardgamearena.com/#!doc/Studio for more information.
 * -----
 *
 * modules/php/Game.php
 *
 * Main game logic. The state machine lives in modules/php/States/*.php:
 * each State class owns its flow (onEnteringState, actions, args, zombie)
 * and delegates rule logic to the public helpers in this class.
 */

namespace Bga\Games\flapjacksandsasquatches;

use Bga\GameFramework\Actions\Debug;
use Bga\GameFramework\UserException;
use Bga\GameFramework\VisibleSystemException;
use Bga\Games\flapjacksandsasquatches\States\CheckReaction;
use Bga\Games\flapjacksandsasquatches\States\CheckTreeComplete;
use Bga\Games\flapjacksandsasquatches\States\ChooseCardToTake;
use Bga\Games\flapjacksandsasquatches\States\ChooseTakeTree;
use Bga\Games\flapjacksandsasquatches\States\ChoppingRoll;
use Bga\Games\flapjacksandsasquatches\States\NextPlayer;
use Bga\Games\flapjacksandsasquatches\States\PlayerTurn;
use Bga\Games\flapjacksandsasquatches\States\PreChoppingRoll;
use Bga\Games\flapjacksandsasquatches\States\ReactionWindow;
use Bga\Games\flapjacksandsasquatches\States\ResolveReaction;
use Bga\Games\flapjacksandsasquatches\States\ResolveCard;
use Bga\Games\flapjacksandsasquatches\States\SasquatchSighting;
use Bga\Games\flapjacksandsasquatches\States\SelectTarget;
use Bga\Games\flapjacksandsasquatches\States\SelectTreesToSwitch;
use Bga\Games\flapjacksandsasquatches\States\StartTurn;

class Game extends \Bga\GameFramework\Table
{
    /** Reserved BGA state id for the end of the game. */
    public const ST_END_GAME = 99;

    // Card definition ids used by specific rules (see material.inc.php)
    public const CARD_APPRENTICE = 3;
    public const CARD_PAUL_BUNYAN = 5;
    public const CARD_STEAL_EQUIPMENT = 6;
    public const CARD_THAT_DARN_SASQUATCH = 7;
    public const CARD_AXE_BREAK = 8;
    public const CARD_LURE_HELP = 15;
    public const CARD_SASQUATCH_MATING = 16;
    public const CARD_STEAL_AXE = 19;
    public const CARD_SWITCH_TAGS = 20;
    public const CARD_TREE_HUGGER = 21;
    public const CARD_FOREST_FIRE = 24;
    public const CARD_LONG_SAW = 25;
    public const CARD_SASQUATCH_SIGHTING = 27;
    // Side of Bacon expansion
    public const CARD_BABE = 31;
    public const CARD_BEAVERS = 32;
    public const CARD_BABE_BISCUIT = 33;
    public const CARD_SASQUATCH_RAMPAGE = 34;
    public const CARD_NORTHERN_JUSTICE = 35;
    public const CARD_GIVE_ME_A_HAND = 36;
    public const CARD_LOG_ROLLING = 37;
    public const CARD_AXE_THROW = 38;
    public const CARD_SPEED_CLIMB = 39;
    public const CARD_CHAINSAW_CARVING = 40;

    // Table options (gameoptions.json)
    public const OPTION_EXPANSION = 100;
    public const EXPANSION_SIDE_OF_BACON = 2;

    // Global (bga->globals) keys
    private const G_PENDING_CARD = "pending_card_id";
    private const G_PENDING_TARGET = "pending_target_id";
    private const G_REACTION_PLAYED = "reaction_played";
    private const G_SWITCH_MY_TREE = "switch_tags_my_tree";
    private const G_SWITCH_TARGET_TREE = "switch_tags_target_tree";
    private const G_CHOSEN_CARD = "chosen_card_id";
    private const G_FIRST_PLAYER = "first_player_id";
    private const G_REACTION_CARD = "reaction_card_type";

    public array $jack_cards;
    public array $tree_cards;
    public array $card_backs;
    public array $game_constants;
    public array $card_locations;
    public $cards;

    function __construct()
    {
        parent::__construct();
        require "material.inc.php";

        $this->cards = $this->deckFactory->createDeck("card");
        // When a deck runs out, reshuffle its own discard pile into it.
        // Tree cards have their own discard so they never mix into the Jack deck.
        $this->cards->autoreshuffle = true;
        $this->cards->autoreshuffle_custom = [
            "deck" => "discard",
            "treedeck" => "treediscard",
        ];
        $this->cards->autoreshuffle_trigger = [
            "obj" => $this,
            "method" => "onDeckReshuffled",
        ];
    }

    /*
        setupNewGame: called once, when a new game is launched.
        Returns the first state class.
    */
    protected function setupNewGame($players, $options = [])
    {
        $gameinfos = $this->getGameinfos();
        $default_colors = $gameinfos["player_colors"];

        $sql =
            "INSERT INTO player (player_id, player_color, player_canal, player_name, player_avatar) VALUES ";
        $values = [];
        foreach ($players as $player_id => $player) {
            $color = array_shift($default_colors);
            $values[] =
                "('" .
                $player_id .
                "','$color','" .
                $player["player_canal"] .
                "','" .
                addslashes($player["player_name"]) .
                "','" .
                addslashes($player["player_avatar"]) .
                "')";
        }
        $sql .= implode(",", $values);
        $this->DbQuery($sql);
        $this->reattributeColorsBasedOnPreferences(
            $players,
            $gameinfos["player_colors"],
        );
        $this->reloadPlayersBasicInfos();

        /************ Start the game initialization *****/

        $this->bga->globals->set(self::G_PENDING_CARD, 0);
        $this->bga->globals->set(self::G_PENDING_TARGET, 0);
        $this->bga->globals->set(self::G_REACTION_PLAYED, false);

        // Statistics (declared in stats.json)
        $this->bga->tableStats->init(
            ["rounds_played", "total_trees_chopped"],
            0,
        );
        $this->bga->playerStats->init(
            [
                "trees_chopped",
                "chops_rolled",
                "axes_broken",
                "sasquatch_cards_played",
                "reaction_cards_played",
                "contests_won",
                "bonus_points",
                "chops_received",
            ],
            0,
        );

        $this->setupCardDecks();

        // Deal initial hands
        foreach (array_keys($this->loadPlayersBasicInfos()) as $player_id) {
            $this->cards->pickCards(
                $this->game_constants["starting_hand_size"],
                "deck",
                $player_id,
            );
        }

        $this->activeNextPlayer();
        // Rounds are counted each time play comes back to this player
        $this->bga->globals->set(
            self::G_FIRST_PLAYER,
            (int) $this->getActivePlayerId(),
        );
        $this->bga->tableStats->set("rounds_played", 1);

        /************ End of the game initialization *****/

        return StartTurn::class;
    }

    /*
        getAllDatas: everything the current player is allowed to see,
        used to (re)build the interface on load / F5.
    */
    protected function getAllDatas()
    {
        $result = [];

        // Card definitions for client
        $result["jackCards"] = $this->jack_cards;
        $result["treeCards"] = $this->tree_cards;
        $result["cardBacks"] = $this->card_backs;
        $result["constants"] = $this->game_constants;

        $current_player_id = (int) $this->getCurrentPlayerId(); // !! Only return information visible by this player !!

        $sql = "SELECT player_id id, player_score score, player_score_aux scoreAux,
                       player_skip_next_turn skipNextTurn, player_current_tree_id currentTreeId
                FROM player ";
        $result["players"] = $this->getCollectionFromDb($sql);

        // Current player's hand (jack cards only)
        $result["hand"] = array_filter(
            $this->cards->getCardsInLocation("hand", $current_player_id),
            fn($card) => $card["type"] === "jack",
        );

        $result["jackDeckCount"] = $this->cards->countCardInLocation("deck");
        $result["treeDeckCount"] = $this->cards->countCardInLocation(
            "treedeck",
        );
        $result["discardCount"] = $this->cards->countCardInLocation("discard");

        $result["topDiscard"] = $this->cards->getCardOnTop("discard");
        $result["handCounts"] = $this->getHandCounts();

        // A card played but not yet resolved (shown in the pending slot)
        $limbo = array_values($this->cards->getCardsInLocation("limbo"));
        $result["pendingCard"] = $limbo
            ? [
                "id" => $limbo[0]["id"],
                "type_arg" => $limbo[0]["type_arg"],
                "player_id" => (int) $this->getActivePlayerId(),
            ]
            : null;

        $result["equipment"] = $this->getObjectListFromDB(
            "SELECT pe.player_id, pe.card_id, pe.equipment_type, c.card_type_arg
             FROM player_equipment pe
             JOIN card c ON pe.card_id = c.card_id",
        );
        $result["helpCards"] = $this->getObjectListFromDB(
            "SELECT ph.player_id, ph.card_id, ph.help_type, c.card_type_arg
             FROM player_help ph
             JOIN card c ON ph.card_id = c.card_id",
        );
        $result["modifiers"] = $this->getObjectListFromDB(
            "SELECT pm.player_id, pm.card_id, pm.modifier_type, pm.modifier_value,
                    pm.is_persistent, pm.source_player_id, c.card_type_arg
             FROM player_modifiers pm
             JOIN card c ON pm.card_id = c.card_id",
        );
        $result["activeTrees"] = $this->getObjectListFromDB(
            "SELECT at.tree_id, at.player_id, at.card_id, at.tree_type,
                    at.chop_count, at.chops_required, at.points_value,
                    c.card_type_arg
             FROM active_tree at
             JOIN card c ON at.card_id = c.card_id",
        );
        $result["cutTrees"] = $this->getObjectListFromDB(
            "SELECT ct.cut_tree_id, ct.player_id, ct.card_id, ct.tree_type,
                    ct.points_value, ct.cut_order, c.card_type_arg
             FROM cut_tree ct
             JOIN card c ON ct.card_id = c.card_id
             ORDER BY ct.cut_order ASC",
        );
        // Speed Climb cards won in contests: bonus points beside the cut pile
        $result["bonusCards"] = array_values(array_map(
            fn($card) => [
                "player_id" => (int) $card["location_arg"],
                "card_id" => (int) $card["id"],
                "card_type_arg" => (int) $card["type_arg"],
            ],
            $this->cards->getCardsInLocation("bonus"),
        ));

        return $result;
    }

    /*
        getGameProgression: 0..100, based on the leading score vs the winning score.
    */
    function getGameProgression()
    {
        $max_score = (int) $this->getUniqueValueFromDB(
            "SELECT MAX(player_score) FROM player",
        );
        $winning_score = $this->game_constants["winning_score"];

        return (int) min(100, floor(($max_score / $winning_score) * 100));
    }

    /**
     * Notification decorator (registered automatically by the framework):
     * fills player_name / target_name from player_id / target_id when the
     * message uses them and they were not supplied explicitly.
     */
    public function decorateNotifArgs(string $message, array $args): array
    {
        if (
            isset($args["player_id"]) &&
            !isset($args["player_name"]) &&
            str_contains($message, '${player_name}')
        ) {
            $args["player_name"] = $this->getPlayerNameById(
                (int) $args["player_id"],
            );
        }
        if (
            isset($args["target_id"]) &&
            !isset($args["target_name"]) &&
            str_contains($message, '${target_name}')
        ) {
            $args["target_name"] = $this->getPlayerNameById(
                (int) $args["target_id"],
            );
        }
        return $args;
    }

    //////////////////////////////////////////////////////////////////////////////
    //////////// Utility functions
    ////////////

    /**
     * Setup card decks - creates and shuffles both Jack Deck and Tree Deck
     */
    function setupCardDecks()
    {
        $deck_cards = [];

        foreach ($this->jack_cards as $card_def) {
            if (
                isset($card_def["qty"]) &&
                $card_def["qty"] > 0 &&
                $this->isCardInGame($card_def)
            ) {
                $deck_cards[] = [
                    "type" => "jack",
                    "type_arg" => $card_def["id"],
                    "nbr" => $card_def["qty"],
                ];
            }
        }

        foreach ($this->tree_cards as $tree_def) {
            $deck_cards[] = [
                "type" => "tree",
                "type_arg" => $tree_def["id"],
                "nbr" => $tree_def["qty"],
            ];
        }

        $this->cards->createCards($deck_cards, "deck");

        // Separate tree cards into tree deck
        foreach ($this->cards->getCardsOfType("tree") as $card_id => $card) {
            $this->cards->moveCard($card_id, "treedeck");
        }

        $this->cards->shuffle("deck"); // Jack Deck
        $this->cards->shuffle("treedeck"); // Tree Deck
    }

    /** Whether the Side of Bacon expansion is played at this table. */
    public function isExpansionOn(): bool
    {
        return (int) ($this->bga->tableOptions->get(self::OPTION_EXPANSION) ?? 1) ===
            self::EXPANSION_SIDE_OF_BACON;
    }

    /** Whether a Jack card is dealt into this table's deck. */
    public function isCardInGame(array $card_def): bool
    {
        return ($card_def["expansion"] ?? null) !== "bacon" ||
            $this->isExpansionOn();
    }

    /**
     * Reaction cards that can block this card at this table: an expansion
     * reaction (Northern Justice) only counts when the expansion is on, so
     * base games never open a reaction window for a steal.
     */
    public function getBlockers(array $card_def): array
    {
        return array_values(
            array_filter(
                $card_def["blockable_by"] ?? [],
                fn($id) => $this->isCardInGame($this->jack_cards[$id]),
            ),
        );
    }

    function getCardDefinitionForCardId($card_id)
    {
        return $this->getCardDefinitionForCard($this->cards->getCard($card_id));
    }

    function getCardDefinitionForCard($card)
    {
        if (!isset($card)) {
            throw new VisibleSystemException("Card not provided");
        }
        $card_type = $card["type"];
        $card_def_id = $card["type_arg"];

        $definition = match ($card_type) {
            "jack" => $this->jack_cards[$card_def_id] ?? null,
            "tree" => $this->tree_cards[$card_def_id] ?? null,
            default => throw new VisibleSystemException(
                "Card type $card_type not found",
            ),
        };

        if (!isset($definition)) {
            throw new VisibleSystemException(
                "Card definition not found for type: $card_type and id: $card_def_id",
            );
        }

        return $definition;
    }

    /** Put a Jack card on top of the discard pile. */
    public function toDiscardPile($card_id): void
    {
        $this->cards->insertCardOnExtremePosition($card_id, "discard", true);
    }

    /** Discard a tree card (trees have their own discard pile). */
    public function toTreeDiscard($card_id): void
    {
        $this->cards->moveCard($card_id, "treediscard");
    }

    /** Deck sizes and the top discard card, for the client's deck displays. */
    public function getDeckCounts(): array
    {
        return [
            "jackDeckCount" => (int) $this->cards->countCardInLocation("deck"),
            "treeDeckCount" => (int) $this->cards->countCardInLocation(
                "treedeck",
            ),
            "discardCount" => (int) $this->cards->countCardInLocation(
                "discard",
            ),
            "topDiscard" => $this->cards->getCardOnTop("discard"),
            "handCounts" => $this->getHandCounts(),
        ];
    }

    /** Number of cards in each player's hand, for the player panels. */
    public function getHandCounts(): array
    {
        $counts = [];
        foreach (array_keys($this->loadPlayersBasicInfos()) as $pid) {
            $counts[(int) $pid] = 0;
        }
        foreach (
            $this->getObjectListFromDB(
                "SELECT card_location_arg pid, COUNT(*) n FROM card
                 WHERE card_location = 'hand' GROUP BY card_location_arg",
            )
            as $row
        ) {
            $counts[(int) $row["pid"]] = (int) $row["n"];
        }
        return $counts;
    }

    /**
     * Tell clients a resolved card has reached the discard pile, so the
     * pending slot (U5) empties. Cards placed in play are moved by their own
     * notification instead.
     */
    public function notifyPendingCardSettled(): void
    {
        $card_id = $this->getPendingCardId();
        if (!$card_id) {
            return;
        }
        $card = $this->cards->getCard($card_id);
        if ($card && $card["location"] === "discard") {
            $this->bga->notify->all("pendingCardSettled", "", [
                "card_id" => $card_id,
                "card_type_arg" => (int) $card["type_arg"],
            ]);
        }
    }

    /** Silent notification that resyncs the deck and discard displays. */
    public function notifyDeckCounts(): void
    {
        $this->bga->notify->all("deckCounts", "", $this->getDeckCounts());
    }

    /** Deck autoreshuffle callback (see constructor). */
    public function onDeckReshuffled($location): void
    {
        $this->bga->notify->all(
            "deckReshuffled",
            $location === "treedeck"
                ? clienttranslate(
                    "The Tree deck is empty: discarded trees are shuffled into a new Tree deck",
                )
                : clienttranslate(
                    "The deck is empty: the discard pile is shuffled into a new deck",
                ),
            $this->getDeckCounts(),
        );
    }

    public function getPendingCardId(): int
    {
        return (int) $this->bga->globals->get(self::G_PENDING_CARD, 0);
    }

    public function getPendingTargetId(): int
    {
        return (int) $this->bga->globals->get(self::G_PENDING_TARGET, 0);
    }

    public function getPendingCardDef(): array
    {
        return $this->getCardDefinitionForCardId($this->getPendingCardId());
    }

    /** The pending card has no effect: put it on the discard pile. */
    public function discardPendingCard(): void
    {
        $card_id = $this->getPendingCardId();
        $card_def = $this->getCardDefinitionForCardId($card_id);
        $this->toDiscardPile($card_id);

        $this->bga->notify->all(
            "pendingCardDiscarded",
            clienttranslate('${card_name} has no effect and is discarded'),
            [
                "player_id" => (int) $this->getActivePlayerId(),
                "card_name" => $card_def["name"],
                "i18n" => ["card_name"],
                "card_id" => $card_id,
                "card_type_arg" => $card_def["id"],
            ],
        );
    }

    public function isSwitchTagsPending(): bool
    {
        $card_def = $this->getPendingCardDef();
        return $card_def["type"] == "action" &&
            $card_def["id"] == self::CARD_SWITCH_TAGS;
    }

    /** Ids of all players except the given one. */
    public function getOpponentIds(int $player_id): array
    {
        $ids = [];
        foreach (array_keys($this->loadPlayersBasicInfos()) as $pid) {
            if ((int) $pid !== $player_id) {
                $ids[] = (int) $pid;
            }
        }
        return $ids;
    }

    private function getHandCard(int $player_id, int $card_id): array
    {
        $card = $this->cards->getCard($card_id);
        if (
            !$card ||
            $card["location"] != "hand" ||
            $card["location_arg"] != $player_id
        ) {
            throw new UserException(
                clienttranslate("This card is not in your hand"),
            );
        }
        return $card;
    }

    private function playerHasCutTree(int $player_id): bool
    {
        return $this->getObjectFromDB(
            "SELECT cut_tree_id FROM cut_tree WHERE player_id = $player_id LIMIT 1",
        ) !== null;
    }

    //////////////////////////////////////////////////////////////////////////////
    //////////// Turn start (state StartTurn)
    ////////////

    /**
     * Draw a tree card if the active player has none, then draw a Jack card.
     */
    public function startTurn(): void
    {
        $player_id = (int) $this->getActivePlayerId();

        $has_tree = $this->getUniqueValueFromDB(
            "SELECT tree_id FROM active_tree WHERE player_id = $player_id",
        );
        if (!$has_tree) {
            $this->drawTreeCard($player_id);
        }
        if (
            (int) $this->getUniqueValueFromDB(
                "SELECT player_redraw_hand FROM player WHERE player_id = $player_id",
            )
        ) {
            $this->drawNewHand($player_id);
        }
        $this->drawJackCard($player_id);
        $this->notifyDeckCounts();
    }

    /** Sasquatch Rampage: a new starting hand, before the usual draw. */
    private function drawNewHand(int $player_id): void
    {
        $this->DbQuery(
            "UPDATE player SET player_redraw_hand = 0 WHERE player_id = $player_id",
        );
        $cards = $this->cards->pickCards(
            $this->game_constants["starting_hand_size"],
            "deck",
            $player_id,
        );
        $this->bga->notify->player($player_id, "cardsDrawn", "", [
            "player_id" => $player_id,
            "cards" => array_values($cards),
        ]);
        $this->bga->notify->all(
            "cardsDrawnPublic",
            clienttranslate('${player_name} draws a new hand of ${count} cards'),
            ["player_id" => $player_id, "count" => count($cards)],
        );
    }

    private function drawTreeCard(int $player_id): void
    {
        $tree_card = $this->cards->pickCard("treedeck", $player_id);
        if (!$tree_card) {
            return;
        }

        // pickCard puts the card in "hand"; move it to the active tree slot
        $this->cards->moveCard($tree_card["id"], "treeactive", $player_id);

        $tree_def = $this->tree_cards[$tree_card["type_arg"]];

        $this->DbQuery(
            "INSERT INTO active_tree (player_id, card_id, tree_type, chop_count, chops_required, points_value)
             VALUES ($player_id, {$tree_card["id"]}, '{$tree_card["type"]}', 0, {$tree_def["chops_required"]}, {$tree_def["points"]})",
        );
        $tree_id = $this->DbGetLastId();
        $this->DbQuery(
            "UPDATE player SET player_current_tree_id = $tree_id WHERE player_id = $player_id",
        );

        $this->bga->notify->all(
            "treeDrawn",
            clienttranslate('${player_name} draws ${tree_name}'),
            [
                "player_id" => $player_id,
                "tree_name" => $tree_def["name"],
                "i18n" => ["tree_name"],
                "tree_id" => $tree_id,
                "card_id" => $tree_card["id"],
                "card_type_arg" => $tree_card["type_arg"],
                "tree_type" => $tree_card["type"],
                "chops_required" => $tree_def["chops_required"],
                "points" => $tree_def["points"],
            ],
        );
    }

    private function drawJackCard(int $player_id): void
    {
        $card = $this->cards->pickCard("deck", $player_id);
        if (!$card) {
            return;
        }

        // Private: the drawn card. Public: only that a card was drawn.
        $this->bga->notify->player($player_id, "cardDrawn", "", [
            "player_id" => $player_id,
            "card" => $card,
        ]);
        $this->bga->notify->all(
            "cardDrawnPublic",
            clienttranslate('${player_name} draws a card'),
            ["player_id" => $player_id],
        );
    }

    //////////////////////////////////////////////////////////////////////////////
    //////////// Playing / discarding (state PlayerTurn)
    ////////////

    public function argPlayerTurn(): array
    {
        $player_id = (int) $this->getActivePlayerId();
        $playable = $this->getPlayableCardIds($player_id);

        // Private: which cards are playable reveals what is in the hand.
        return [
            "_private" => [
                $player_id => [
                    "playableCardIds" => $playable,
                    "canDiscard" => count($playable) === 0,
                ],
            ],
        ];
    }

    /**
     * Throws a UserException if the card cannot currently be played by the player.
     */
    private function assertCardPlayable(int $player_id, array $card_def): void
    {
        if ($card_def["type"] === "reaction") {
            throw new UserException(
                clienttranslate(
                    "Reaction cards can only be played in response to another player's card",
                ),
            );
        }

        if (
            $card_def["id"] == self::CARD_BABE_BISCUIT &&
            $this->findBabeToLure($player_id) === null
        ) {
            throw new UserException(
                clienttranslate(
                    "Babe is not with an opponent or on the discard pile",
                ),
            );
        }

        $targeted = $card_def["targeted"] ?? false;
        if ($targeted !== "others" && $targeted !== "any") {
            return;
        }

        // Switch Tags: the active player must also have a cut tree to swap
        if (
            $card_def["id"] == self::CARD_SWITCH_TAGS &&
            !$this->playerHasCutTree($player_id)
        ) {
            throw new UserException(
                clienttranslate(
                    "You need a tree in your cut pile to play Switch Tags",
                ),
            );
        }

        if (count($this->getValidTargets($card_def, $player_id)) === 0) {
            throw new UserException(
                clienttranslate("This card has no valid target right now"),
            );
        }
    }

    /** Hand card ids the player could legally play right now (used by zombies). */
    public function getPlayableCardIds(int $player_id): array
    {
        $ids = [];
        foreach (
            $this->cards->getCardsInLocation("hand", $player_id)
            as $card
        ) {
            if ($card["type"] !== "jack") {
                continue;
            }
            $card_def = $this->getCardDefinitionForCard($card);
            try {
                $this->assertCardPlayable($player_id, $card_def);
                $ids[] = (int) $card["id"];
            } catch (UserException $e) {
                // not playable
            }
        }
        return $ids;
    }

    public function getHandCardIds(int $player_id): array
    {
        return array_map(
            "intval",
            array_keys($this->cards->getCardsInLocation("hand", $player_id)),
        );
    }

    /**
     * Play a card from hand. Returns the next state.
     */
    public function playCard(int $player_id, int $card_id): string
    {
        $card = $this->getHandCard($player_id, $card_id);
        $card_def = $this->getCardDefinitionForCard($card);

        $this->assertCardPlayable($player_id, $card_def);

        // Move card to limbo (pending until resolution)
        $this->cards->moveCard($card_id, "limbo");
        $this->bga->globals->set(self::G_PENDING_CARD, $card_id);
        $this->bga->globals->set(self::G_PENDING_TARGET, 0);

        if ($card_def["type"] === "sasquatch") {
            $this->bga->playerStats->inc(
                "sasquatch_cards_played",
                1,
                $player_id,
            );
        }

        // Cards placed on yourself get their log line from the placement
        // ("equips X", "gains X", "X is applied to ..."), not a second one.
        $self_placed =
            ($card_def["targeted"] ?? false) === "self" &&
            in_array($card_def["type"], ["equipment", "help", "plus_minus"]);
        $this->bga->notify->all(
            "cardPlayed",
            $self_placed ? "" : clienttranslate('${player_name} plays ${card_name}'),
            [
                "player_id" => $player_id,
                "card_name" => $card_def["name"],
                "i18n" => ["card_name"],
                "card_id" => $card_id,
                "card_type" => $card_def["type"],
                "card_type_arg" => $card_def["id"],
            ],
        );

        $targeted = $card_def["targeted"] ?? false;
        if ($targeted === "others" || $targeted === "any") {
            return SelectTarget::class;
        }
        if ($targeted === "self") {
            $this->bga->globals->set(self::G_PENDING_TARGET, $player_id);
        }
        return CheckReaction::class;
    }

    /**
     * Discard a card from hand. Returns the next state.
     */
    public function discardCard(int $player_id, int $card_id): string
    {
        $card = $this->getHandCard($player_id, $card_id);

        // Printed rules: you may only discard if you cannot play any card.
        if (count($this->getPlayableCardIds($player_id)) > 0) {
            throw new UserException(
                clienttranslate(
                    "You can only discard when none of your cards can be played",
                ),
            );
        }

        $this->toDiscardPile($card_id);

        $this->bga->notify->all(
            "cardDiscarded",
            clienttranslate('${player_name} discards a card'),
            [
                "player_id" => $player_id,
                "card_id" => $card_id,
                "card_type_arg" => $card["type_arg"],
            ],
        );

        return PreChoppingRoll::class;
    }

    //////////////////////////////////////////////////////////////////////////////
    //////////// Targeting (state SelectTarget)
    ////////////

    public function argSelectTarget(): array
    {
        $player_id = (int) $this->getActivePlayerId();
        $card_def = $this->getPendingCardDef();

        return [
            "card_name" => $card_def["name"],
            "i18n" => ["card_name"],
            "targeted" => $card_def["targeted"] ?? false,
            "valid_targets" => $this->getValidTargets($card_def, $player_id),
        ];
    }

    /**
     * Valid target player ids for a card, filtering out players who have
     * equipment that prevents the card's effect.
     */
    public function getValidTargets(array $card_def, int $player_id): array
    {
        $targeted = $card_def["targeted"] ?? false;
        $valid_targets = [];
        $prevents_card_def_id = $card_def["preventable_by"] ?? null;

        foreach (array_keys($this->loadPlayersBasicInfos()) as $pid) {
            $pid = (int) $pid;
            if ($targeted === "others" && $pid == $player_id) {
                continue;
            }

            // Skip players who have equipment that prevents this card
            if ($prevents_card_def_id !== null) {
                $has_prevention = $this->getObjectFromDB(
                    "SELECT pe.equipment_id FROM player_equipment pe
                     JOIN card c ON pe.card_id = c.card_id
                     WHERE pe.player_id = $pid
                     AND c.card_type_arg = $prevents_card_def_id
                     AND c.card_type = 'jack'",
                );
                if ($has_prevention) {
                    continue;
                }
            }

            // Axe Break: target must have a breakable axe
            if ($card_def["id"] == self::CARD_AXE_BREAK) {
                $axe = $this->getObjectFromDB(
                    "SELECT pe.equipment_id, c.card_type_arg
                     FROM player_equipment pe
                     JOIN card c ON pe.card_id = c.card_id
                     WHERE pe.player_id = $pid AND pe.equipment_type = 'axe'",
                );
                if (!$axe) {
                    continue;
                }
                $axe_def = $this->jack_cards[intval($axe["card_type_arg"])];
                if (!empty($axe_def["unbreakable"])) {
                    continue;
                }
            }

            // Steal Axe / Steal Equipment / Lure Help: target must have something to take
            if (
                $card_def["id"] == self::CARD_STEAL_AXE &&
                !$this->getObjectFromDB(
                    "SELECT equipment_id FROM player_equipment
                     WHERE player_id = $pid AND equipment_type = 'axe' LIMIT 1",
                )
            ) {
                continue;
            }
            if (
                $card_def["id"] == self::CARD_STEAL_EQUIPMENT &&
                !$this->getObjectFromDB(
                    "SELECT equipment_id FROM player_equipment
                     WHERE player_id = $pid LIMIT 1",
                )
            ) {
                continue;
            }
            if (
                $card_def["id"] == self::CARD_LURE_HELP &&
                !$this->getObjectFromDB(
                    "SELECT help_id FROM player_help
                     WHERE player_id = $pid AND help_type <> 'babe' LIMIT 1",
                )
            ) {
                continue;
            }

            // Beavers: target must have a tree in play
            if (
                $card_def["id"] == self::CARD_BEAVERS &&
                !$this->getObjectFromDB(
                    "SELECT tree_id FROM active_tree WHERE player_id = $pid",
                )
            ) {
                continue;
            }

            // Switch Tags: target must have at least one cut tree
            if (
                $card_def["id"] == self::CARD_SWITCH_TAGS &&
                !$this->playerHasCutTree($pid)
            ) {
                continue;
            }

            $valid_targets[] = $pid;
        }

        return $valid_targets;
    }

    /** Take back the card being targeted (U2): it returns to the hand. */
    public function cancelPendingCard(int $player_id): string
    {
        $card_id = $this->getPendingCardId();
        $card_def = $this->getCardDefinitionForCardId($card_id);

        $this->cards->moveCard($card_id, "hand", $player_id);
        if ($card_def["type"] === "sasquatch") {
            // counted in playCard; the card was not played after all
            $this->bga->playerStats->inc("sasquatch_cards_played", -1, $player_id);
        }
        $this->bga->globals->delete(
            self::G_PENDING_CARD,
            self::G_PENDING_TARGET,
        );

        $this->bga->notify->all(
            "cardReturned",
            clienttranslate('${player_name} takes back ${card_name}'),
            [
                "player_id" => $player_id,
                "card_name" => $card_def["name"],
                "i18n" => ["card_name"],
                "card_id" => $card_id,
                "card_type_arg" => $card_def["id"],
            ],
        );
        return PlayerTurn::class;
    }

    public function selectTarget(int $player_id, int $target_id): string
    {
        $players = $this->loadPlayersBasicInfos();
        if (!isset($players[$target_id])) {
            throw new UserException(clienttranslate("Invalid target player"));
        }

        $card_def = $this->getPendingCardDef();
        $targeted = $card_def["targeted"] ?? false;

        if ($targeted === "others" && $target_id == $player_id) {
            throw new UserException(
                clienttranslate("You cannot target yourself with this card"),
            );
        }

        if (
            !in_array(
                $target_id,
                $this->getValidTargets($card_def, $player_id),
            )
        ) {
            throw new UserException(
                clienttranslate(
                    "This player's equipment prevents this card from affecting them",
                ),
            );
        }

        $this->bga->globals->set(self::G_PENDING_TARGET, $target_id);

        $this->bga->notify->all(
            "targetSelected",
            clienttranslate('${player_name} targets ${target_name}'),
            [
                "player_id" => $player_id,
                "target_id" => $target_id,
            ],
        );

        return CheckReaction::class;
    }

    //////////////////////////////////////////////////////////////////////////////
    //////////// Switch Tags tree selection (state SelectTreesToSwitch)
    ////////////

    public function argSelectTreesToSwitch(): array
    {
        $player_id = (int) $this->getActivePlayerId();
        $target_id = $this->getPendingTargetId();
        $card_def = $this->getPendingCardDef();

        $sql = "SELECT ct.cut_tree_id, ct.card_id, ct.tree_type, ct.points_value, c.card_type_arg
                FROM cut_tree ct JOIN card c ON ct.card_id = c.card_id
                WHERE ct.player_id = ";

        return [
            "card_name" => $card_def["name"],
            "i18n" => ["card_name"],
            "my_trees" => $this->getObjectListFromDB($sql . $player_id),
            "target_trees" => $this->getObjectListFromDB($sql . $target_id),
            "target_id" => $target_id,
        ];
    }

    public function selectTreesToSwitch(
        int $player_id,
        int $my_cut_tree_id,
        int $target_cut_tree_id,
    ): string {
        $target_id = $this->getPendingTargetId();

        $my_tree = $this->getObjectFromDB(
            "SELECT cut_tree_id FROM cut_tree
             WHERE cut_tree_id = $my_cut_tree_id AND player_id = $player_id",
        );
        $target_tree = $this->getObjectFromDB(
            "SELECT cut_tree_id FROM cut_tree
             WHERE cut_tree_id = $target_cut_tree_id AND player_id = $target_id",
        );

        if (!$my_tree || !$target_tree) {
            throw new UserException(clienttranslate("Invalid tree selection"));
        }

        $this->bga->globals->set(self::G_SWITCH_MY_TREE, $my_cut_tree_id);
        $this->bga->globals->set(
            self::G_SWITCH_TARGET_TREE,
            $target_cut_tree_id,
        );

        return ResolveCard::class;
    }

    //////////////////////////////////////////////////////////////////////////////
    //////////// Reactions (states CheckReaction, ReactionWindow, ResolveReaction)
    ////////////

    /**
     * Players (other than the one who played it) holding a card that can
     * block the pending card.
     */
    public function getReactors(): array
    {
        $blockable_by = $this->getBlockers($this->getPendingCardDef());
        if (!$blockable_by) {
            return [];
        }

        $playing_player_id = (int) $this->getActivePlayerId();
        $reactors = [];
        foreach ($this->getOpponentIds($playing_player_id) as $pid) {
            foreach ($this->cards->getCardsInLocation("hand", $pid) as $card) {
                if (
                    $card["type"] === "jack" &&
                    in_array((int) $card["type_arg"], $blockable_by)
                ) {
                    $reactors[] = $pid;
                    break;
                }
            }
        }
        return $reactors;
    }

    /** Where to go once no reaction is pending / the card was not blocked. */
    public function getPostReactionState(): string
    {
        return $this->isSwitchTagsPending()
            ? SelectTreesToSwitch::class
            : ResolveCard::class;
    }

    public function checkReaction(): string
    {
        $this->bga->globals->set(self::G_REACTION_PLAYED, false);

        if (!$this->getBlockers($this->getPendingCardDef())) {
            return $this->getPostReactionState();
        }
        // Real time: every opponent gets the window (see ReactionWindow), so
        // nobody learns who holds a reaction card. Turn-based: only holders,
        // otherwise every blockable card would wait for all opponents.
        if (
            $this->bga->tableOptions->isRealTime() ||
            count($this->getReactors()) > 0
        ) {
            return ReactionWindow::class;
        }
        return $this->getPostReactionState();
    }

    /** Players to activate in the reaction window. */
    public function getReactionWindowPlayers(): array
    {
        return $this->bga->tableOptions->isRealTime()
            ? $this->getOpponentIds((int) $this->getActivePlayerId())
            : $this->getReactors();
    }

    /** Ids of the cards in a player's hand that can block the pending card. */
    public function getReactionCardIds(int $player_id): array
    {
        $blockable_by = $this->getBlockers($this->getPendingCardDef());
        $ids = [];
        foreach ($this->cards->getCardsInLocation("hand", $player_id) as $card) {
            if (
                $card["type"] === "jack" &&
                in_array((int) $card["type_arg"], $blockable_by)
            ) {
                $ids[] = (int) $card["id"];
            }
        }
        return $ids;
    }

    public function argReactionWindow(): array
    {
        $pending_card_id = $this->getPendingCardId();
        $target_player_id = $this->getPendingTargetId();
        $card_def = $this->getCardDefinitionForCardId($pending_card_id);

        $target_name = $target_player_id
            ? $this->getPlayerNameById($target_player_id)
            : "";

        // Private: which of each opponent's cards can block this one.
        $private = [];
        foreach (
            $this->getOpponentIds((int) $this->getActivePlayerId())
            as $pid
        ) {
            $private[$pid] = [
                "reactionCardIds" => $this->getReactionCardIds($pid),
            ];
        }

        return [
            "card_name" => $card_def["name"],
            "i18n" => ["card_name"],
            "card_id" => $pending_card_id,
            "card_type" => $card_def["type"],
            "card_type_arg" => $card_def["id"],
            "actplayer_name" => $this->getPlayerNameById(
                (int) $this->getActivePlayerId(),
            ),
            "target_name" => $target_name,
            // Nested message so " on X" is translated as a whole
            "target_desc" => $target_name
                ? [
                    "log" => clienttranslate(' on ${target_name}'),
                    "args" => ["target_name" => $target_name],
                ]
                : "",
            "target_id" => $target_player_id,
            "_private" => $private,
        ];
    }

    public function playReaction(int $player_id, int $card_id): void
    {
        $card = $this->getHandCard($player_id, $card_id);
        $card_def = $this->getCardDefinitionForCard($card);

        if ($card_def["type"] !== "reaction") {
            throw new UserException(
                clienttranslate("This card cannot be played as a reaction"),
            );
        }

        $pending_def = $this->getPendingCardDef();
        if (!in_array($card_def["id"], $this->getBlockers($pending_def))) {
            throw new UserException(
                clienttranslate("This reaction cannot block that card"),
            );
        }

        $this->toDiscardPile($card_id);
        $this->bga->globals->set(self::G_REACTION_PLAYED, true);
        $this->bga->globals->set(self::G_REACTION_CARD, $card_def["id"]);
        $this->bga->playerStats->inc("reaction_cards_played", 1, $player_id);

        $this->bga->notify->all(
            "reactionPlayed",
            clienttranslate('${player_name} plays ${card_name} as a reaction!'),
            [
                "player_id" => $player_id,
                "card_name" => $card_def["name"],
                "i18n" => ["card_name"],
                "card_id" => $card_id,
                "card_type" => $card_def["type"],
                "card_type_arg" => $card_def["id"],
            ],
        );

        // Reaction cards are immediately replaced. Same pattern as a normal
        // draw: the private notification carries the card but no log line,
        // so a reloaded log can't show the draw before the reaction.
        $new_card = $this->cards->pickCard("deck", $player_id);
        if ($new_card) {
            $this->bga->notify->player($player_id, "cardDrawn", "", [
                "player_id" => $player_id,
                "card" => $new_card,
            ]);
            $this->bga->notify->all(
                "cardDrawnPublic",
                clienttranslate('${player_name} draws a replacement card'),
                ["player_id" => $player_id],
            );
        }

        // One block is enough: close the window for everyone else.
        $this->gamestate->setAllPlayersNonMultiactive(ResolveReaction::class);
    }

    public function passReaction(int $player_id): void
    {
        // No log line: with every opponent prompted, one "passes" line per
        // player would flood the log for each Sasquatch / Tree Hugger card.
        $this->bga->notify->all(
            "reactionPassed",
            "",
            ["player_id" => $player_id],
        );

        $this->gamestate->setPlayerNonMultiactive(
            $player_id,
            ResolveReaction::class,
        );
    }

    public function resolveReaction(): string
    {
        $reaction_played = (bool) $this->bga->globals->get(
            self::G_REACTION_PLAYED,
            false,
        );
        $this->bga->globals->set(self::G_REACTION_PLAYED, false);

        if (!$reaction_played) {
            return $this->getPostReactionState();
        }

        // Card was blocked: discard it and skip to the chopping roll
        $active_player_id = (int) $this->getActivePlayerId();
        $pending_card_id = $this->getPendingCardId();
        $card_def = $this->getCardDefinitionForCardId($pending_card_id);
        $this->toDiscardPile($pending_card_id);

        $this->bga->notify->all(
            "cardBlocked",
            clienttranslate(
                '${player_name}\'s ${card_name} is blocked by a reaction!',
            ),
            [
                "player_id" => $active_player_id,
                "card_name" => $card_def["name"],
                "i18n" => ["card_name"],
                "card_id" => $pending_card_id,
                "card_type_arg" => $card_def["id"],
            ],
        );

        // Northern Justice: the player caught stealing loses this turn's roll
        $reaction_card = (int) $this->bga->globals->get(self::G_REACTION_CARD, 0);
        $this->bga->globals->delete(self::G_REACTION_CARD);
        if ($reaction_card === self::CARD_NORTHERN_JUSTICE) {
            $this->bga->notify->all(
                "caughtStealing",
                clienttranslate(
                    '${player_name} is caught stealing and loses their chopping roll this turn',
                ),
                ["player_id" => $active_player_id],
            );
            return CheckTreeComplete::class;
        }

        return PreChoppingRoll::class;
    }

    //////////////////////////////////////////////////////////////////////////////
    //////////// Card resolution (state ResolveCard)
    ////////////

    /**
     * Execute the effect of the pending card. Returns the next state.
     */
    public function resolvePendingCard(): string
    {
        $pending_card_id = $this->getPendingCardId();
        $card_def = $this->getCardDefinitionForCardId($pending_card_id);
        $target_id = $this->getPendingTargetId();
        $player_id = (int) $this->getActivePlayerId();

        switch ($card_def["type"]) {
            case "equipment":
                $this->resolveEquipment($pending_card_id, $card_def, $target_id);
                break;

            case "plus_minus":
                $this->resolvePlusMinus($pending_card_id, $card_def, $target_id);
                break;

            case "help":
                $this->resolveHelp($pending_card_id, $card_def, $target_id);
                break;

            case "action":
                $next = $this->resolveAction(
                    $pending_card_id,
                    $card_def,
                    $target_id,
                    $player_id,
                );
                if ($next !== null) {
                    return $next;
                }
                break;

            case "contest":
                $this->resolveContest(
                    $pending_card_id,
                    $card_def,
                    $target_id,
                    $player_id,
                );
                break;

            case "sasquatch":
                $next = $this->resolveSasquatch(
                    $pending_card_id,
                    $card_def,
                    $target_id,
                    $player_id,
                );
                if ($next !== null) {
                    return $next;
                }
                break;

            default:
                // Cards without an effect here (e.g. a reaction played on your own turn)
                $this->toDiscardPile($pending_card_id);
                break;
        }

        return PreChoppingRoll::class;
    }

    /**
     * Equipment: place it in the target player's equipment area.
     * Enforces uniqueness by subtype (one axe, one gloves, one boots).
     */
    function resolveEquipment($card_id, $card_def, $target_id)
    {
        $subtype = $card_def["subtype"];

        $existing = $this->getObjectFromDB(
            "SELECT equipment_id, card_id FROM player_equipment
             WHERE player_id = $target_id AND equipment_type = '$subtype'",
        );

        if ($existing) {
            $this->DbQuery(
                "DELETE FROM player_equipment WHERE equipment_id = " .
                    $existing["equipment_id"],
            );
            $this->toDiscardPile($existing["card_id"]);
            $old_card_def = $this->getCardDefinitionForCardId(
                $existing["card_id"],
            );

            $this->bga->notify->all(
                "equipmentDiscarded",
                clienttranslate('${player_name}\'s ${card_name} is discarded'),
                [
                    "player_id" => $target_id,
                    "card_name" => $old_card_def["name"],
                    "i18n" => ["card_name"],
                    "card_id" => $existing["card_id"],
                    "card_type_arg" => $old_card_def["id"],
                ],
            );
        }

        $this->DbQuery(
            "INSERT INTO player_equipment (player_id, card_id, equipment_type)
             VALUES ($target_id, $card_id, '$subtype')",
        );
        $this->cards->moveCard($card_id, "equipment", $target_id);

        $this->bga->notify->all(
            "equipmentPlaced",
            clienttranslate('${player_name} equips ${card_name}'),
            [
                "player_id" => $target_id,
                "card_name" => $card_def["name"],
                "i18n" => ["card_name"],
                "card_id" => $card_id,
                "card_type_arg" => $card_def["id"],
                "equipment_type" => $subtype,
            ],
        );

        // Remove any active modifiers that are removable by this equipment
        $equip_def_id = $card_def["id"];
        $removable_modifiers = $this->getObjectListFromDB(
            "SELECT pm.modifier_id, pm.card_id, c.card_type_arg
             FROM player_modifiers pm
             JOIN card c ON pm.card_id = c.card_id
             WHERE pm.player_id = $target_id",
        );
        foreach ($removable_modifiers as $mod) {
            $mod_def = $this->jack_cards[intval($mod["card_type_arg"])];
            if (
                isset($mod_def["removable_by"]) &&
                $mod_def["removable_by"] == $equip_def_id
            ) {
                $this->DbQuery(
                    "DELETE FROM player_modifiers WHERE modifier_id = " .
                        $mod["modifier_id"],
                );
                $this->toDiscardPile($mod["card_id"]);
                $this->bga->notify->all(
                    "modifierRemoved",
                    clienttranslate(
                        '${card_name} is removed by ${player_name}\'s ${equipment_name}',
                    ),
                    [
                        "player_id" => $target_id,
                        "card_name" => $mod_def["name"],
                        "card_id" => $mod["card_id"],
                        "card_type_arg" => $mod_def["id"],
                        "equipment_name" => $card_def["name"],
                        "i18n" => ["card_name", "equipment_name"],
                    ],
                );
            }
        }
    }

    /**
     * Plus/minus modifier: apply it to the target player.
     * Checks preventable_by for immediate prevention.
     */
    function resolvePlusMinus($card_id, $card_def, $target_id)
    {
        if (isset($card_def["preventable_by"])) {
            $prevents_card_def_id = $card_def["preventable_by"];
            $has_prevention = $this->getObjectFromDB(
                "SELECT pe.equipment_id FROM player_equipment pe
                 JOIN card c ON pe.card_id = c.card_id
                 WHERE pe.player_id = $target_id
                 AND c.card_type_arg = $prevents_card_def_id
                 AND c.card_type = 'jack'",
            );

            if ($has_prevention) {
                $this->toDiscardPile($card_id);
                $preventing_def = $this->jack_cards[$prevents_card_def_id];

                $this->bga->notify->all(
                    "modifierPrevented",
                    clienttranslate(
                        '${card_name} is prevented by ${player_name}\'s ${preventing_card}',
                    ),
                    [
                        "player_id" => $target_id,
                        "card_name" => $card_def["name"],
                        "card_id" => $card_id,
                        "card_type_arg" => $card_def["id"],
                        "preventing_card" => $preventing_def["name"],
                        "i18n" => ["card_name", "preventing_card"],
                    ],
                );
                return;
            }
        }

        // Printed rules: only one of any card in play per player, so a
        // second copy replaces the first instead of stacking.
        $same = $this->getObjectFromDB(
            "SELECT pm.modifier_id, pm.card_id FROM player_modifiers pm
             JOIN card c ON pm.card_id = c.card_id
             WHERE pm.player_id = $target_id
             AND c.card_type_arg = {$card_def["id"]} AND c.card_type = 'jack'
             LIMIT 1",
        );
        if ($same) {
            $this->DbQuery(
                "DELETE FROM player_modifiers WHERE modifier_id = " .
                    $same["modifier_id"],
            );
            $this->toDiscardPile($same["card_id"]);
            $this->bga->notify->all(
                "modifierRemoved",
                clienttranslate(
                    '${player_name}\'s old ${card_name} is replaced by the new one',
                ),
                [
                    "player_id" => $target_id,
                    "card_name" => $card_def["name"],
                    "i18n" => ["card_name"],
                    "card_id" => $same["card_id"],
                    "card_type_arg" => $card_def["id"],
                ],
            );
        }

        $modifier_value = $card_def["modifier"];
        $is_persistent = !empty($card_def["persistent"]) ? 1 : 0;
        $modifier_type = strtolower(str_replace(" ", "_", $card_def["name"]));

        $this->DbQuery(
            "INSERT INTO player_modifiers (player_id, card_id, modifier_type, modifier_value, is_persistent)
             VALUES ($target_id, $card_id, '$modifier_type', $modifier_value, $is_persistent)",
        );
        $this->cards->moveCard($card_id, "modifier", $target_id);

        $this->bga->notify->all(
            "modifierApplied",
            clienttranslate('${card_name} is applied to ${player_name}'),
            [
                "player_id" => $target_id,
                "card_name" => $card_def["name"],
                "i18n" => ["card_name"],
                "card_id" => $card_id,
                "card_type_arg" => $card_def["id"],
                "modifier_value" => $modifier_value,
                "is_persistent" => $is_persistent,
            ],
        );
    }

    /**
     * Help card: place it in the target player's help area.
     * Enforces uniqueness by card definition id.
     */
    function resolveHelp($card_id, $card_def, $target_id)
    {
        $help_type = strtolower(str_replace(" ", "_", $card_def["name"]));
        $card_def_id = $card_def["id"];

        $existing = $this->getObjectFromDB(
            "SELECT ph.help_id, ph.card_id FROM player_help ph
             JOIN card c ON ph.card_id = c.card_id
             WHERE ph.player_id = $target_id
             AND c.card_type_arg = $card_def_id
             AND c.card_type = 'jack'",
        );

        $replaced_card_id = null;
        if ($existing) {
            $replaced_card_id = $existing["card_id"];
            $this->DbQuery(
                "DELETE FROM player_help WHERE help_id = " .
                    $existing["help_id"],
            );
            $this->toDiscardPile($existing["card_id"]);
        }

        $this->DbQuery(
            "INSERT INTO player_help (player_id, card_id, help_type)
             VALUES ($target_id, $card_id, '$help_type')",
        );
        $this->cards->moveCard($card_id, "help", $target_id);

        $this->bga->notify->all(
            "helpPlaced",
            clienttranslate('${player_name} gains ${card_name}'),
            [
                "player_id" => $target_id,
                "card_name" => $card_def["name"],
                "i18n" => ["card_name"],
                "card_id" => $card_id,
                "card_type_arg" => $card_def["id"],
                "help_type" => $help_type,
                "replaced_card_id" => $replaced_card_id,
            ],
        );
    }

    /**
     * Action card, by card definition id. Returns a state to go to, or null
     * for the default (chopping roll).
     */
    function resolveAction($card_id, $card_def, $target_id, $player_id): ?string
    {
        switch ($card_def["id"]) {
            case self::CARD_PAUL_BUNYAN:
                $this->resolvePaulBunyan($card_id);
                break;

            case self::CARD_AXE_BREAK:
                $this->resolveAxeBreak($card_id, $target_id);
                break;

            case self::CARD_FOREST_FIRE:
                $this->resolveForestFire($card_id);
                break;

            case self::CARD_STEAL_EQUIPMENT:
                return $this->resolveStealEquipment(
                    $card_id,
                    $target_id,
                    $player_id,
                );

            case self::CARD_STEAL_AXE:
                $this->resolveStealAxe($card_id, $target_id, $player_id);
                break;

            case self::CARD_LURE_HELP:
                return $this->resolveLureHelp($card_id, $target_id, $player_id);

            case self::CARD_SWITCH_TAGS:
                return $this->resolveSwitchTags(
                    $card_id,
                    $target_id,
                    $player_id,
                );

            case self::CARD_TREE_HUGGER:
                $this->resolveTreeHugger($card_id, $target_id);
                break;

            case self::CARD_BEAVERS:
                $this->resolveBeavers($card_id, $target_id);
                break;

            case self::CARD_BABE_BISCUIT:
                $this->resolveBabeBiscuit($card_id, $player_id);
                break;

            case self::CARD_GIVE_ME_A_HAND:
                $this->resolveGiveMeAHand($card_id, $target_id, $player_id);
                break;

            default:
                $this->toDiscardPile($card_id);
                break;
        }
        return null;
    }

    /**
     * Paul Bunyan: all trees in play are chopped down and scored.
     */
    function resolvePaulBunyan($card_id)
    {
        $this->toDiscardPile($card_id);

        $active_trees = $this->getObjectListFromDB(
            "SELECT tree_id, player_id, card_id, tree_type, chops_required, points_value
             FROM active_tree",
        );

        foreach ($active_trees as $tree) {
            $tree_player_id = (int) $tree["player_id"];
            $cut_order = $this->getUniqueValueFromDB(
                "SELECT COALESCE(MAX(cut_order), 0) + 1 FROM cut_tree
                 WHERE player_id = $tree_player_id",
            );

            $this->DbQuery(
                "INSERT INTO cut_tree (player_id, card_id, tree_type, points_value, cut_order)
                 VALUES ($tree_player_id, {$tree["card_id"]}, '{$tree["tree_type"]}', {$tree["points_value"]}, $cut_order)",
            );
            $cut_tree_id = $this->DbGetLastId();
            $this->DbQuery(
                "DELETE FROM active_tree WHERE tree_id = " . $tree["tree_id"],
            );
            $this->cards->moveCard(
                $tree["card_id"],
                "treecut",
                $tree_player_id,
            );

            $tree_def = $this->getCardDefinitionForCardId($tree["card_id"]);

            $this->bga->playerScore->inc(
                $tree_player_id,
                (int) $tree["points_value"],
            );
            $this->DbQuery(
                "UPDATE player SET player_current_tree_id = NULL WHERE player_id = $tree_player_id",
            );
            $this->bga->playerStats->inc("trees_chopped", 1, $tree_player_id);
            $this->bga->tableStats->inc("total_trees_chopped", 1);
            $new_score = $this->getUniqueValueFromDB(
                "SELECT player_score FROM player WHERE player_id = $tree_player_id",
            );

            $this->bga->notify->all(
                "treeCompleted",
                clienttranslate(
                    'Paul Bunyan chops down ${player_name}\'s ${tree_name}!',
                ),
                [
                    "player_id" => $tree_player_id,
                    "tree_name" => $tree_def["name"],
                    "i18n" => ["tree_name"],
                    "points" => $tree["points_value"],
                    "card_type_arg" => $tree_def["id"],
                    "tree_id" => $cut_tree_id,
                    "new_score" => $new_score,
                ],
            );
        }
    }

    /**
     * Axe Break: target player's axe is discarded. Cannot break a Titanium Axe.
     */
    function resolveAxeBreak($card_id, $target_id)
    {
        $this->toDiscardPile($card_id);

        $axe = $this->getObjectFromDB(
            "SELECT pe.equipment_id, pe.card_id FROM player_equipment pe
             WHERE pe.player_id = $target_id AND pe.equipment_type = 'axe'",
        );
        if (!$axe) {
            return;
        }

        $axe_card_def = $this->getCardDefinitionForCardId($axe["card_id"]);

        if (!empty($axe_card_def["unbreakable"])) {
            $this->bga->notify->all(
                "axeBreakFailed",
                clienttranslate(
                    '${player_name}\'s ${card_name} cannot be broken!',
                ),
                [
                    "player_id" => $target_id,
                    "card_name" => $axe_card_def["name"],
                    "i18n" => ["card_name"],
                ],
            );
            return;
        }

        $this->DbQuery(
            "DELETE FROM player_equipment WHERE equipment_id = " .
                $axe["equipment_id"],
        );
        $this->toDiscardPile($axe["card_id"]);
        $this->bga->playerStats->inc("axes_broken", 1, $target_id);

        $this->bga->notify->all(
            "equipmentDiscarded",
            clienttranslate('${player_name}\'s ${card_name} breaks!'),
            [
                "player_id" => $target_id,
                "card_name" => $axe_card_def["name"],
                "i18n" => ["card_name"],
                "card_id" => $axe["card_id"],
                "card_type_arg" => $axe_card_def["id"],
            ],
        );
    }

    /**
     * Forest Fire: all active trees are destroyed (no points scored).
     */
    /**
     * Beavers: the target's tree in play is discarded, with its chop tokens.
     */
    function resolveBeavers($card_id, $target_id)
    {
        $this->toDiscardPile($card_id);

        $tree = $this->getObjectFromDB(
            "SELECT tree_id, card_id FROM active_tree WHERE player_id = $target_id",
        );
        if (!$tree) {
            return;
        }
        $this->DbQuery("DELETE FROM active_tree WHERE tree_id = " . $tree["tree_id"]);
        $this->toTreeDiscard($tree["card_id"]);
        $this->DbQuery(
            "UPDATE player SET player_current_tree_id = NULL WHERE player_id = $target_id",
        );

        $tree_def = $this->getCardDefinitionForCardId($tree["card_id"]);
        $this->bga->notify->all(
            "treeDiscarded",
            clienttranslate('Beavers fell ${player_name}\'s ${tree_name}!'),
            [
                "player_id" => $target_id,
                "tree_name" => $tree_def["name"],
                "i18n" => ["tree_name"],
            ],
        );
    }

    /**
     * Where Babe can be lured from by this player: ["from" => "player",
     * "help" => row] for an opponent's Babe, ["from" => "discard",
     * "card_id" => id] for the discard pile, or null.
     */
    private function findBabeToLure(int $player_id): ?array
    {
        $help = $this->getObjectFromDB(
            "SELECT help_id, player_id, card_id, help_type FROM player_help
             WHERE help_type = 'babe' LIMIT 1",
        );
        if ($help) {
            return (int) $help["player_id"] === $player_id
                ? null
                : ["from" => "player", "help" => $help];
        }
        $in_discard = $this->cards->getCardsOfTypeInLocation(
            "jack",
            self::CARD_BABE,
            "discard",
        );
        if ($in_discard) {
            return ["from" => "discard", "card_id" => (int) array_key_first($in_discard)];
        }
        return null;
    }

    /**
     * Babe Biscuit: take Babe from the opponent who has it, or from the
     * discard pile.
     */
    function resolveBabeBiscuit($card_id, $player_id)
    {
        $babe = $this->findBabeToLure($player_id);
        $this->toDiscardPile($card_id);
        if ($babe === null) {
            return;
        }

        if ($babe["from"] === "player") {
            $help = $babe["help"];
            $from_id = (int) $help["player_id"];
            $babe_card_id = (int) $help["card_id"];
            $this->DbQuery("DELETE FROM player_help WHERE help_id = " . $help["help_id"]);
        } else {
            $from_id = 0;
            $babe_card_id = $babe["card_id"];
        }

        $this->DbQuery(
            "INSERT INTO player_help (player_id, card_id, help_type)
             VALUES ($player_id, $babe_card_id, 'babe')",
        );
        $this->cards->moveCard($babe_card_id, "help", $player_id);

        $args = [
            "player_id" => $player_id,
            "card_name" => $this->jack_cards[self::CARD_BABE]["name"],
            "i18n" => ["card_name"],
            "card_id" => $babe_card_id,
            "card_type_arg" => self::CARD_BABE,
            "replaced_card_id" => null,
        ];
        if ($from_id) {
            $args["target_id"] = $from_id;
            $this->bga->notify->all(
                "helpStolen",
                clienttranslate('${player_name} lures ${card_name} from ${target_name}'),
                $args,
            );
        } else {
            $this->bga->notify->all(
                "helpFromDiscard",
                clienttranslate('${player_name} lures ${card_name} from the discard pile'),
                $args,
            );
        }
    }

    /**
     * Sasquatch Rampage: every player discards their hand, and draws a new
     * hand at the beginning of their next turn (see startTurn).
     */
    function resolveSasquatchRampage($card_id)
    {
        $this->toDiscardPile($card_id);

        foreach (array_keys($this->loadPlayersBasicInfos()) as $pid) {
            $pid = (int) $pid;
            $hand = $this->cards->getCardsInLocation("hand", $pid);
            foreach ($hand as $card) {
                $this->toDiscardPile($card["id"]);
            }
            $this->bga->notify->all(
                "handDiscarded",
                clienttranslate('${player_name} discards their hand (${count} cards)'),
                [
                    "player_id" => $pid,
                    "count" => count($hand),
                    // The cards are face up on the discard pile from now on
                    "cards" => array_values(
                        array_map(
                            fn($c) => [
                                "id" => (int) $c["id"],
                                "type_arg" => (int) $c["type_arg"],
                            ],
                            $hand,
                        ),
                    ),
                ],
            );
        }
        $this->DbQuery("UPDATE player SET player_redraw_hand = 1");
    }

    function resolveForestFire($card_id)
    {
        $this->toDiscardPile($card_id);

        $active_trees = $this->getObjectListFromDB(
            "SELECT tree_id, player_id, card_id FROM active_tree",
        );

        foreach ($active_trees as $tree) {
            $this->DbQuery(
                "DELETE FROM active_tree WHERE tree_id = " . $tree["tree_id"],
            );
            $this->toTreeDiscard($tree["card_id"]);
        }
        $this->DbQuery("UPDATE player SET player_current_tree_id = NULL");

        $this->bga->notify->all(
            "forestFire",
            clienttranslate("Forest Fire! All trees in play are destroyed!"),
            [
                "affected_players" => array_column($active_trees, "player_id"),
            ],
        );
    }

    /**
     * Steal Equipment: take one equipment card from target.
     * TODO: let the player choose when the target has several.
     */
    function resolveStealEquipment($card_id, $target_id, $player_id): ?string
    {
        $equipment = $this->takeChosenCard(
            $this->getObjectListFromDB(
                "SELECT equipment_id, card_id, equipment_type FROM player_equipment
                 WHERE player_id = $target_id",
            ),
        );
        if ($equipment === false) {
            return ChooseCardToTake::class;
        }

        $this->toDiscardPile($card_id);
        if ($equipment) {
            $this->transferEquipment($equipment, $target_id, $player_id);
        }
        return null;
    }

    /**
     * U9: pick the card to take from the target's candidates. Returns the
     * chosen row, the only row when there is one, null when there is none,
     * or false when the player still has to choose.
     */
    private function takeChosenCard(array $candidates): array|false|null
    {
        if (count($candidates) <= 1) {
            return $candidates[0] ?? null;
        }
        $chosen = (int) $this->bga->globals->get(self::G_CHOSEN_CARD, 0);
        $this->bga->globals->delete(self::G_CHOSEN_CARD);
        foreach ($candidates as $row) {
            if ((int) $row["card_id"] === $chosen) {
                return $row;
            }
        }
        return false;
    }

    /** Cards the active player may take with Steal Equipment / Lure Help. */
    public function getCardsToTake(): array
    {
        $target_id = $this->getPendingTargetId();
        $lure = $this->getPendingCardDef()["id"] == self::CARD_LURE_HELP;
        $table = $lure ? "player_help" : "player_equipment";
        // Lure Help cannot take Babe: only Babe Biscuit lures Babe
        $no_babe = $lure ? "AND t.help_type <> 'babe'" : "";
        $rows = $this->getObjectListFromDB(
            "SELECT t.card_id, c.card_type_arg FROM $table t
             JOIN card c ON t.card_id = c.card_id
             WHERE t.player_id = $target_id $no_babe",
        );
        return array_map(
            fn($row) => [
                "card_id" => (int) $row["card_id"],
                "card_type_arg" => (int) $row["card_type_arg"],
                "name" => $this->jack_cards[(int) $row["card_type_arg"]]["name"],
            ],
            $rows,
        );
    }

    public function argChooseCardToTake(): array
    {
        $target_id = $this->getPendingTargetId();
        $cards = $this->getCardsToTake();
        return [
            "card_name" => $this->getPendingCardDef()["name"],
            "target_id" => $target_id,
            "target_name" => $this->getPlayerNameById($target_id),
            "cards" => $cards,
            "i18n" => ["card_name"],
        ];
    }

    public function chooseCardToTake(int $card_id): string
    {
        if (!in_array($card_id, array_column($this->getCardsToTake(), "card_id"))) {
            throw new UserException(clienttranslate("You cannot take that card"));
        }
        $this->bga->globals->set(self::G_CHOSEN_CARD, $card_id);
        return ResolveCard::class;
    }

    /**
     * Steal Axe: take the target's axe.
     */
    function resolveStealAxe($card_id, $target_id, $player_id)
    {
        $this->toDiscardPile($card_id);

        $axe = $this->getObjectFromDB(
            "SELECT equipment_id, card_id, equipment_type FROM player_equipment
             WHERE player_id = $target_id AND equipment_type = 'axe' LIMIT 1",
        );

        if ($axe) {
            $this->transferEquipment($axe, $target_id, $player_id);
        }
    }

    /**
     * Transfer an equipment card from one player to another.
     * If the receiver already has the same subtype, the old one is discarded.
     */
    function transferEquipment($equipment, $from_id, $to_id)
    {
        $subtype = $equipment["equipment_type"];
        $eq_card_id = $equipment["card_id"];
        $eq_card_def = $this->getCardDefinitionForCardId($eq_card_id);

        $this->DbQuery(
            "DELETE FROM player_equipment WHERE equipment_id = " .
                $equipment["equipment_id"],
        );

        $replaced_card_id = null;
        $existing = $this->getObjectFromDB(
            "SELECT equipment_id, card_id FROM player_equipment
             WHERE player_id = $to_id AND equipment_type = '$subtype'",
        );
        if ($existing) {
            $replaced_card_id = $existing["card_id"];
            $this->DbQuery(
                "DELETE FROM player_equipment WHERE equipment_id = " .
                    $existing["equipment_id"],
            );
            $this->toDiscardPile($existing["card_id"]);
        }

        $this->DbQuery(
            "INSERT INTO player_equipment (player_id, card_id, equipment_type)
             VALUES ($to_id, $eq_card_id, '$subtype')",
        );
        $this->cards->moveCard($eq_card_id, "equipment", $to_id);

        $this->bga->notify->all(
            "equipmentStolen",
            clienttranslate(
                '${player_name} takes ${card_name} from ${target_name}',
            ),
            [
                "player_id" => $to_id,
                "target_id" => $from_id,
                "card_name" => $eq_card_def["name"],
                "i18n" => ["card_name"],
                "card_id" => $eq_card_id,
                "card_type_arg" => $eq_card_def["id"],
                "equipment_type" => $subtype,
                "replaced_card_id" => $replaced_card_id,
            ],
        );
    }

    /**
     * Lure Help: steal Apprentice or Long Saw and Partner from target.
     * TODO: let the player choose when the target has several.
     */
    function resolveLureHelp($card_id, $target_id, $player_id): ?string
    {
        $help = $this->takeChosenCard(
            $this->getObjectListFromDB(
                "SELECT help_id, card_id, help_type FROM player_help
                 WHERE player_id = $target_id AND help_type <> 'babe'",
            ),
        );
        if ($help === false) {
            return ChooseCardToTake::class;
        }

        $this->toDiscardPile($card_id);
        if (!$help) {
            return null;
        }

        $help_card_def = $this->getCardDefinitionForCardId($help["card_id"]);

        $this->DbQuery(
            "DELETE FROM player_help WHERE help_id = " . $help["help_id"],
        );

        // If player already has the same help card, discard the old one
        $existing = $this->getObjectFromDB(
            "SELECT ph.help_id, ph.card_id FROM player_help ph
             JOIN card c ON ph.card_id = c.card_id
             WHERE ph.player_id = $player_id
             AND c.card_type_arg = {$help_card_def["id"]}
             AND c.card_type = 'jack'",
        );
        $replaced_card_id = null;
        if ($existing) {
            $replaced_card_id = $existing["card_id"];
            $this->DbQuery(
                "DELETE FROM player_help WHERE help_id = " .
                    $existing["help_id"],
            );
            $this->toDiscardPile($existing["card_id"]);
        }

        $help_type = $help["help_type"];
        $this->DbQuery(
            "INSERT INTO player_help (player_id, card_id, help_type)
             VALUES ($player_id, {$help["card_id"]}, '$help_type')",
        );
        $this->cards->moveCard($help["card_id"], "help", $player_id);

        $this->bga->notify->all(
            "helpStolen",
            clienttranslate(
                '${player_name} lures ${card_name} from ${target_name}',
            ),
            [
                "player_id" => $player_id,
                "target_id" => $target_id,
                "card_name" => $help_card_def["name"],
                "i18n" => ["card_name"],
                "card_id" => $help["card_id"],
                "card_type_arg" => $help_card_def["id"],
                "replaced_card_id" => $replaced_card_id,
            ],
        );
        return null;
    }

    /**
     * Switch Tags: exchange a cut tree with the target player, using the
     * selections stored by selectTreesToSwitch. Returns SelectTreesToSwitch
     * if the selection is missing/invalid, null otherwise.
     */
    function resolveSwitchTags($card_id, $target_id, $player_id): ?string
    {
        $my_tree_id = (int) $this->bga->globals->get(self::G_SWITCH_MY_TREE, 0);
        $target_tree_id = (int) $this->bga->globals->get(
            self::G_SWITCH_TARGET_TREE,
            0,
        );

        $sql = "SELECT ct.cut_tree_id, ct.card_id, ct.tree_type, ct.points_value, c.card_type_arg
                FROM cut_tree ct
                JOIN card c ON ct.card_id = c.card_id
                WHERE ct.cut_tree_id = ";
        $my_tree = $my_tree_id
            ? $this->getObjectFromDB($sql . $my_tree_id)
            : null;
        $their_tree = $target_tree_id
            ? $this->getObjectFromDB($sql . $target_tree_id)
            : null;

        $this->bga->globals->delete(
            self::G_SWITCH_MY_TREE,
            self::G_SWITCH_TARGET_TREE,
        );

        if (!$my_tree || !$their_tree) {
            return SelectTreesToSwitch::class;
        }

        $this->toDiscardPile($card_id);

        $this->DbQuery(
            "UPDATE cut_tree SET player_id = $target_id
             WHERE cut_tree_id = " . $my_tree["cut_tree_id"],
        );
        $this->DbQuery(
            "UPDATE cut_tree SET player_id = $player_id
             WHERE cut_tree_id = " . $their_tree["cut_tree_id"],
        );
        $this->cards->moveCard($my_tree["card_id"], "treecut", $target_id);
        $this->cards->moveCard($their_tree["card_id"], "treecut", $player_id);

        $my_new_score = $this->recomputeScore($player_id);
        $their_new_score = $this->recomputeScore($target_id);

        $this->bga->notify->all(
            "switchTags",
            clienttranslate(
                '${player_name} switches a cut tree with ${target_name}',
            ),
            [
                "player_id" => $player_id,
                "target_id" => $target_id,
                "player_new_score" => $my_new_score,
                "target_new_score" => $their_new_score,
                "player_tree" => $my_tree,
                "target_tree" => $their_tree,
            ],
        );

        return null;
    }

    /**
     * Give Me a Hand (Side of Bacon): the card waits in the target's play
     * area; on their next chopping roll one chop goes to the player's tree
     * (see giveChops). Like any card, one copy per player: a new one
     * replaces the old.
     */
    function resolveGiveMeAHand($card_id, $target_id, $player_id): void
    {
        $same = $this->getObjectFromDB(
            "SELECT pm.modifier_id, pm.card_id FROM player_modifiers pm
             JOIN card c ON pm.card_id = c.card_id
             WHERE pm.player_id = $target_id AND c.card_type = 'jack'
             AND c.card_type_arg = " . self::CARD_GIVE_ME_A_HAND . " LIMIT 1",
        );
        if ($same) {
            $this->DbQuery(
                "DELETE FROM player_modifiers WHERE modifier_id = " .
                    $same["modifier_id"],
            );
            $this->toDiscardPile($same["card_id"]);
            $this->bga->notify->all(
                "modifierRemoved",
                clienttranslate(
                    '${player_name}\'s old ${card_name} is replaced by the new one',
                ),
                [
                    "player_id" => $target_id,
                    "card_name" => $this->jack_cards[self::CARD_GIVE_ME_A_HAND]["name"],
                    "i18n" => ["card_name"],
                    "card_id" => $same["card_id"],
                    "card_type_arg" => self::CARD_GIVE_ME_A_HAND,
                ],
            );
        }

        $this->DbQuery(
            "INSERT INTO player_modifiers
                (player_id, card_id, modifier_type, modifier_value, is_persistent, source_player_id)
             VALUES ($target_id, $card_id, 'give_me_a_hand', 0, 0, $player_id)",
        );
        $this->cards->moveCard($card_id, "modifier", $target_id);

        $this->bga->notify->all(
            "modifierApplied",
            clienttranslate(
                '${player_name} must give ${source_name} one chop on their next chopping roll',
            ),
            [
                "player_id" => $target_id,
                "source_name" => $this->getPlayerNameById($player_id),
                "card_id" => $card_id,
                "card_type_arg" => self::CARD_GIVE_ME_A_HAND,
                "modifier_value" => 0,
                "is_persistent" => 0,
            ],
        );
    }

    /**
     * Give Me a Hand: before the chops of a real chopping roll are applied,
     * each Give Me a Hand on the roller takes one of them (while any are
     * left) for its owner's tree in play. Lowers $chops to what is left for
     * the roller and returns, per chop given, the card and the chopGiven
     * notification args, to send after the roll itself (sendChopsGiven).
     * Helper dice (Apprentice, Babe) never come here. A card that gave no
     * chop (no chop rolled, or its owner has no tree) waits in play for the
     * next roll, like a help card: cleanupNonPersistentModifiers skips it.
     */
    private function giveChops(int $player_id, int &$chops): array
    {
        $given = [];
        $hands = $this->getObjectListFromDB(
            "SELECT modifier_id, card_id, source_player_id FROM player_modifiers
             WHERE player_id = $player_id AND source_player_id IS NOT NULL
             ORDER BY modifier_id",
        );
        foreach ($hands as $hand) {
            if ($chops <= 0) {
                break;
            }
            $source_id = (int) $hand["source_player_id"];
            $tree = $this->getObjectFromDB(
                "SELECT tree_id, card_id, chop_count, chops_required
                 FROM active_tree WHERE player_id = $source_id",
            );
            if (!$tree) {
                continue; // no tree to chop: the chop stays with the roller
            }
            $chops--;
            $this->bga->playerStats->inc("chops_received", 1, $source_id);
            $new_count = min(
                (int) $tree["chop_count"] + 1,
                (int) $tree["chops_required"],
            );
            $this->DbQuery(
                "UPDATE active_tree SET chop_count = $new_count
                 WHERE tree_id = " . $tree["tree_id"],
            );
            $tree_def = $this->getCardDefinitionForCardId($tree["card_id"]);
            $given[] = [
                "modifier_id" => (int) $hand["modifier_id"],
                "card_id" => (int) $hand["card_id"],
                "player_id" => $player_id,
                "target_id" => $source_id,
                "target_name" => $this->getPlayerNameById($source_id),
                "tree_name" => $tree_def["name"],
                "i18n" => ["tree_name"],
                "new_chop_count" => $new_count,
            ];
        }
        return $given;
    }

    /** Give Me a Hand: log each chop given, then discard the cards used up. */
    private function sendChopsGiven(array $chops_given): void
    {
        foreach ($chops_given as $args) {
            $this->bga->notify->all(
                "chopGiven",
                clienttranslate(
                    '${player_name} gives a hand: one chop goes to ${target_name}\'s ${tree_name}',
                ),
                $args,
            );
            $this->DbQuery(
                "DELETE FROM player_modifiers WHERE modifier_id = " .
                    $args["modifier_id"],
            );
            $this->toDiscardPile($args["card_id"]);
            $this->bga->notify->all(
                "modifierRemoved",
                clienttranslate('${card_name} is discarded from ${player_name}'),
                [
                    "player_id" => $args["player_id"],
                    "card_name" => $this->jack_cards[self::CARD_GIVE_ME_A_HAND]["name"],
                    "i18n" => ["card_name"],
                    "card_id" => $args["card_id"],
                    "card_type_arg" => self::CARD_GIVE_ME_A_HAND,
                ],
            );
        }
    }

    /**
     * Contests (Side of Bacon): the player and the target each roll one die,
     * rolling again on a tie; the higher roll wins the card's prize.
     */
    function resolveContest($card_id, $card_def, $target_id, $player_id): void
    {
        $round = 0;
        do {
            $round++;
            $player_die = bga_rand(1, 6);
            $target_die = bga_rand(1, 6);
            $this->bga->notify->all(
                "contestRoll",
                $player_die === $target_die
                    ? clienttranslate(
                        '${card_name}: ${player_name} rolls ${player_die}, ${target_name} rolls ${target_die}. A tie: both roll again',
                    )
                    : clienttranslate(
                        '${card_name}: ${player_name} rolls ${player_die}, ${target_name} rolls ${target_die}',
                    ),
                [
                    "player_id" => $player_id,
                    "target_id" => $target_id,
                    "card_name" => $card_def["name"],
                    "i18n" => ["card_name"],
                    "card_type_arg" => $card_def["id"],
                    "player_die" => $player_die,
                    "target_die" => $target_die,
                    "round" => $round,
                ],
            );
        } while ($player_die === $target_die);

        $winner_id = $player_die > $target_die ? $player_id : $target_id;
        $loser_id = $winner_id === $player_id ? $target_id : $player_id;
        $this->bga->playerStats->inc("contests_won", 1, $winner_id);
        $this->bga->notify->all(
            "contestWon",
            clienttranslate('${player_name} wins ${card_name} against ${target_name}'),
            [
                "player_id" => $winner_id,
                "target_id" => $loser_id,
                "card_name" => $card_def["name"],
                "i18n" => ["card_name"],
                "card_type_arg" => $card_def["id"],
            ],
        );

        switch ($card_def["id"]) {
            case self::CARD_LOG_ROLLING:
                $this->toDiscardPile($card_id);
                $this->DbQuery(
                    "UPDATE player SET player_skip_next_turn = 1
                     WHERE player_id = $loser_id",
                );
                $this->bga->notify->all(
                    "loseNextTurn",
                    clienttranslate(
                        '${player_name} falls off the log and loses their next turn!',
                    ),
                    ["player_id" => $loser_id],
                );
                break;

            case self::CARD_AXE_THROW:
                // A +2 plus/minus card, spent on the winner's next chopping roll
                $this->resolvePlusMinus($card_id, $card_def, $winner_id);
                break;

            case self::CARD_SPEED_CLIMB:
                $this->cards->moveCard($card_id, "bonus", $winner_id);
                $this->bga->playerStats->inc(
                    "bonus_points",
                    (int) $card_def["points"],
                    $winner_id,
                );
                $score = $this->recomputeScore($winner_id);
                $this->bga->notify->all(
                    "bonusPoints",
                    clienttranslate('${player_name} gains ${points} points from ${card_name}'),
                    [
                        "player_id" => $winner_id,
                        "points" => $card_def["points"],
                        "card_name" => $card_def["name"],
                        "i18n" => ["card_name"],
                        "card_id" => $card_id,
                        "card_type_arg" => $card_def["id"],
                        "new_score" => $score,
                    ],
                );
                break;

            case self::CARD_CHAINSAW_CARVING:
                // Equipment of its own subtype (see getChoppingRollInfo)
                $this->resolveEquipment($card_id, $card_def, $winner_id);
                break;

            default:
                $this->toDiscardPile($card_id);
                break;
        }
    }

    /**
     * Set a player's score from their cut trees plus bonus cards (Speed
     * Climb), after a change that is not a simple addition.
     */
    public function recomputeScore(int $player_id): int
    {
        $score = (int) $this->getUniqueValueFromDB(
            "SELECT COALESCE(SUM(points_value), 0) FROM cut_tree
             WHERE player_id = $player_id",
        );
        foreach ($this->cards->getCardsInLocation("bonus", $player_id) as $card) {
            $score += (int) ($this->jack_cards[(int) $card["type_arg"]]["points"] ?? 0);
        }
        $this->bga->playerScore->set($player_id, $score);
        return $score;
    }

    /**
     * Tree Hugger: target loses their next turn.
     */
    function resolveTreeHugger($card_id, $target_id)
    {
        $this->toDiscardPile($card_id);

        $this->DbQuery(
            "UPDATE player SET player_skip_next_turn = 1
             WHERE player_id = $target_id",
        );

        $this->bga->notify->all(
            "treeHugger",
            clienttranslate('${player_name} loses their next turn!'),
            ["player_id" => $target_id],
        );
    }

    /**
     * Sasquatch cards: all discard every help card in play (unless debunked,
     * which is handled by the reaction system). Returns a state to go to,
     * or null for the default (chopping roll).
     */
    function resolveSasquatch($card_id, $card_def, $target_id, $player_id): ?string
    {
        $this->discardAllHelpCards();

        switch ($card_def["id"]) {
            case self::CARD_THAT_DARN_SASQUATCH:
                $this->resolveThatDarnSasquatch($card_id);
                return null;

            case self::CARD_SASQUATCH_MATING:
                return $this->resolveSasquatchMating(
                    $card_id,
                    $target_id,
                    $player_id,
                );

            case self::CARD_SASQUATCH_SIGHTING:
                $this->toDiscardPile($card_id);
                return SasquatchSighting::class;

            case self::CARD_SASQUATCH_RAMPAGE:
                $this->resolveSasquatchRampage($card_id);
                return null;

            default:
                $this->toDiscardPile($card_id);
                return null;
        }
    }

    /**
     * Discard all help cards in play for all players.
     */
    function discardAllHelpCards()
    {
        $all_help = $this->getObjectListFromDB(
            "SELECT help_id, player_id, card_id FROM player_help",
        );

        foreach ($all_help as $help) {
            $this->DbQuery(
                "DELETE FROM player_help WHERE help_id = " . $help["help_id"],
            );
            $this->toDiscardPile($help["card_id"]);

            $help_card_def = $this->getCardDefinitionForCardId(
                $help["card_id"],
            );
            $this->bga->notify->all(
                "helpDiscarded",
                clienttranslate(
                    '${player_name}\'s ${card_name} is scared away by the Sasquatch!',
                ),
                [
                    "player_id" => (int) $help["player_id"],
                    "card_name" => $help_card_def["name"],
                    "i18n" => ["card_name"],
                    "card_id" => $help["card_id"],
                    "card_type_arg" => $help_card_def["id"],
                ],
            );
        }
    }

    /**
     * That Darn Sasquatch: all equipment in play is discarded.
     */
    function resolveThatDarnSasquatch($card_id)
    {
        $this->toDiscardPile($card_id);

        $all_equipment = $this->getObjectListFromDB(
            "SELECT equipment_id, player_id, card_id FROM player_equipment",
        );

        foreach ($all_equipment as $equip) {
            $this->DbQuery(
                "DELETE FROM player_equipment WHERE equipment_id = " .
                    $equip["equipment_id"],
            );
            $this->toDiscardPile($equip["card_id"]);

            $equip_card_def = $this->getCardDefinitionForCardId(
                $equip["card_id"],
            );
            $this->bga->notify->all(
                "equipmentDiscarded",
                clienttranslate('${player_name}\'s ${card_name} is discarded!'),
                [
                    "player_id" => (int) $equip["player_id"],
                    "card_name" => $equip_card_def["name"],
                    "i18n" => ["card_name"],
                    "card_id" => $equip["card_id"],
                    "card_type_arg" => $equip_card_def["id"],
                ],
            );
        }
    }

    /**
     * Sasquatch Mating Season: target loses next turn; the active player may
     * then take the target's tree (state ChooseTakeTree).
     */
    function resolveSasquatchMating($card_id, $target_id, $player_id): ?string
    {
        $this->toDiscardPile($card_id);

        $this->DbQuery(
            "UPDATE player SET player_skip_next_turn = 1
             WHERE player_id = $target_id",
        );

        $this->bga->notify->all(
            "sasquatchMating",
            clienttranslate('${player_name} loses their next turn!'),
            [
                "player_id" => $target_id,
                "active_id" => $player_id,
                "active_name" => $this->getPlayerNameById($player_id),
            ],
        );

        $their_tree = $this->getObjectFromDB(
            "SELECT tree_id FROM active_tree WHERE player_id = $target_id",
        );

        return $their_tree ? ChooseTakeTree::class : null;
    }

    public function argChooseTakeTree(): array
    {
        $target_id = $this->getPendingTargetId();
        $player_id = (int) $this->getActivePlayerId();
        return [
            "target_id" => $target_id,
            "target_name" => $this->getPlayerNameById($target_id),
            "their_tree" => $this->describeActiveTree(
                $target_id,
                clienttranslate('${tree_name} (${chops}/${required} chops)'),
            ),
            "my_tree" => $this->describeActiveTree(
                $player_id,
                clienttranslate(
                    ' (your ${tree_name} at ${chops}/${required} chops is discarded)',
                ),
            ),
        ];
    }

    /** A player's active tree as a nested, translatable message ("" if none). */
    private function describeActiveTree(int $player_id, string $log): array|string
    {
        $tree = $this->getObjectFromDB(
            "SELECT at.chop_count, at.chops_required, c.card_type_arg
             FROM active_tree at JOIN card c ON at.card_id = c.card_id
             WHERE at.player_id = $player_id",
        );
        if (!$tree) {
            return "";
        }
        return [
            "log" => $log,
            "args" => [
                "tree_name" => $this->tree_cards[(int) $tree["card_type_arg"]]["name"],
                "i18n" => ["tree_name"],
                "chops" => (int) $tree["chop_count"],
                "required" => (int) $tree["chops_required"],
            ],
        ];
    }

    /**
     * Active player chooses whether to take the target's tree.
     */
    public function chooseTakeTree(int $player_id, bool $take_tree): string
    {
        $target_id = $this->getPendingTargetId();

        if ($take_tree) {
            $my_tree = $this->getObjectFromDB(
                "SELECT tree_id, card_id FROM active_tree
                 WHERE player_id = $player_id",
            );
            $their_tree = $this->getObjectFromDB(
                "SELECT at.tree_id, at.card_id, at.tree_type, at.chop_count, at.chops_required, at.points_value,
                        c.card_type_arg
                 FROM active_tree at
                 JOIN card c ON at.card_id = c.card_id
                 WHERE at.player_id = $target_id",
            );

            if ($their_tree) {
                $this->DbQuery(
                    "UPDATE active_tree SET player_id = $player_id
                     WHERE tree_id = " . $their_tree["tree_id"],
                );
                $this->cards->moveCard(
                    $their_tree["card_id"],
                    "treeactive",
                    $player_id,
                );

                if ($my_tree) {
                    $this->DbQuery(
                        "DELETE FROM active_tree WHERE tree_id = " .
                            $my_tree["tree_id"],
                    );
                    $this->toTreeDiscard($my_tree["card_id"]);
                }
                $this->DbQuery(
                    "UPDATE player SET player_current_tree_id = {$their_tree["tree_id"]}
                     WHERE player_id = $player_id",
                );
                $this->DbQuery(
                    "UPDATE player SET player_current_tree_id = NULL WHERE player_id = $target_id",
                );

                $this->bga->notify->all(
                    "treeTaken",
                    clienttranslate(
                        '${active_name} takes ${player_name}\'s tree!',
                    ),
                    [
                        "player_id" => $target_id,
                        "active_id" => $player_id,
                        "active_name" => $this->getPlayerNameById($player_id),
                        "tree" => $their_tree,
                    ],
                );
            }
        } else {
            $this->bga->notify->all(
                "treeTakeDeclined",
                clienttranslate(
                    '${active_name} declines to take ${player_name}\'s tree',
                ),
                [
                    "player_id" => $target_id,
                    "active_id" => $player_id,
                    "active_name" => $this->getPlayerNameById($player_id),
                ],
            );
        }

        return PreChoppingRoll::class;
    }

    //////////////////////////////////////////////////////////////////////////////
    //////////// Sasquatch Sighting (state SasquatchSighting)
    ////////////

    /**
     * An opponent rolls one die: 1-3 loses their next turn, 4-6 is safe.
     */
    public function rollSave(int $player_id): void
    {
        $roll = bga_rand(1, 6);
        $loses_turn = $roll <= 3;

        if ($loses_turn) {
            $this->DbQuery(
                "UPDATE player SET player_skip_next_turn = 1
                 WHERE player_id = $player_id",
            );
        }

        $this->bga->notify->all(
            "sasquatchSightingRoll",
            $loses_turn
                ? clienttranslate(
                    '${player_name} rolls ${roll_result} and loses their next turn!',
                )
                : clienttranslate(
                    '${player_name} rolls ${roll_result} and is safe!',
                ),
            [
                "player_id" => $player_id,
                "roll_result" => $roll,
                "loses_turn" => $loses_turn,
            ],
        );
    }

    /** Sasquatch Sighting: every opponent rolls in turn order, starting left. */
    public function rollAllSaves(): void
    {
        $active = (int) $this->getActivePlayerId();
        $pid = (int) $this->getPlayerAfter($active);
        while ($pid !== $active) {
            $this->rollSave($pid);
            $pid = (int) $this->getPlayerAfter($pid);
        }
    }

    //////////////////////////////////////////////////////////////////////////////
    //////////// Chopping roll (states PreChoppingRoll, ChoppingRoll)
    ////////////

    /**
     * Decide whether the active player gets a chopping roll.
     */
    public function preChoppingRoll(): string
    {
        $player_id = (int) $this->getActivePlayerId();
        // Every card play, discard and reaction path passes through here.
        $this->notifyDeckCounts();

        $has_tree = $this->getObjectFromDB(
            "SELECT tree_id FROM active_tree WHERE player_id = $player_id",
        );
        $has_helper = count($this->getHelpers($player_id)) > 0;

        if (
            $has_tree &&
            ($this->playerHasChoppingTool($player_id) || $has_helper)
        ) {
            return ChoppingRoll::class;
        }

        $this->bga->notify->all(
            "choppingSkipped",
            !$has_tree
                ? clienttranslate(
                    '${player_name} has no active tree — chopping roll skipped',
                )
                : clienttranslate(
                    '${player_name} has no axe or help — chopping roll skipped',
                ),
            ["player_id" => $player_id],
        );
        return CheckTreeComplete::class;
    }

    /**
     * Whether a player has an axe, a chainsaw or Long Saw & Partner.
     */
    function playerHasChoppingTool($player_id)
    {
        $long_saw = $this->getObjectFromDB(
            "SELECT help_id FROM player_help
             WHERE player_id = $player_id AND help_type = 'long_saw_and_partner'",
        );
        if ($long_saw) {
            return true;
        }
        $tool = $this->getObjectFromDB(
            "SELECT equipment_id FROM player_equipment
             WHERE player_id = $player_id AND equipment_type IN ('axe', 'chainsaw')
             LIMIT 1",
        );
        return $tool !== null;
    }

    /**
     * Help cards that roll their own separate dice (Apprentice: 1, Babe: 2),
     * as [card def id => number of dice], in play order.
     */
    public function getHelpers(int $player_id): array
    {
        $helpers = [];
        foreach (
            $this->getObjectListFromDB(
                "SELECT c.card_type_arg FROM player_help ph
                 JOIN card c ON ph.card_id = c.card_id
                 WHERE ph.player_id = $player_id ORDER BY ph.help_id",
            )
            as $row
        ) {
            $def = $this->jack_cards[(int) $row["card_type_arg"]];
            if (!empty($def["helper_dice"])) {
                $helpers[$def["id"]] = $def["helper_dice"];
            }
        }
        return $helpers;
    }

    public function argChoppingRoll(): array
    {
        $player_id = (int) $this->getActivePlayerId();
        $info = $this->getChoppingRollInfo($player_id);
        $helpers = $this->getHelpers($player_id);
        return [
            "total_dice" => $info["total_dice"],
            "using_long_saw" => $info["using_long_saw"],
            "has_apprentice" => isset($helpers[self::CARD_APPRENTICE]),
            "has_babe" => isset($helpers[self::CARD_BABE]),
            "tool_name" => $info["tool_name"],
            "i18n" => ["tool_name"],
        ];
    }

    /**
     * Chopping roll info for a player (dice count, tool type, etc.)
     */
    function getChoppingRollInfo($player_id)
    {
        $long_saw = $this->getObjectFromDB(
            "SELECT ph.help_id, ph.card_id FROM player_help ph
             WHERE ph.player_id = $player_id AND ph.help_type = 'long_saw_and_partner'",
        );
        $axe = $this->getObjectFromDB(
            "SELECT pe.equipment_id, pe.card_id, c.card_type_arg
             FROM player_equipment pe
             JOIN card c ON pe.card_id = c.card_id
             WHERE pe.player_id = $player_id AND pe.equipment_type = 'axe'",
        );

        // Side of Bacon: a chainsaw won in Chainsaw Carving replaces the axe
        $chainsaw = $this->getObjectFromDB(
            "SELECT equipment_id, card_id FROM player_equipment
             WHERE player_id = $player_id AND equipment_type = 'chainsaw'",
        );

        $using_long_saw = $long_saw !== null;
        // Precedence: Long Saw & Partner, then the chainsaw, then the axe
        $using_chainsaw = !$using_long_saw && $chainsaw !== null;

        if ($using_long_saw) {
            $base_dice = $this->game_constants["long_saw_dice"];
            $tool_name = clienttranslate("Long Saw & Partner");
        } elseif ($using_chainsaw) {
            $base_dice = $this->game_constants["chainsaw_dice"];
            $tool_name = clienttranslate("Chainsaw");
        } elseif ($axe) {
            $base_dice = $this->game_constants["base_axe_dice"];
            $axe_def = $this->jack_cards[intval($axe["card_type_arg"])];
            $tool_name = $axe_def["name"];
            if (isset($axe_def["modifier"])) {
                $base_dice += $axe_def["modifier"];
            }
        } else {
            // Apprentice / Babe only, no main dice
            $base_dice = 0;
            $tool_name = "";
        }

        // No modifiers unless you have at least one base die
        $modifier_sum = 0;
        if ($base_dice > 0) {
            $modifier_sum = intval(
                $this->getUniqueValueFromDB(
                    "SELECT COALESCE(SUM(modifier_value), 0) FROM player_modifiers WHERE player_id = $player_id",
                ),
            );
        }

        return [
            "total_dice" => max(0, $base_dice + $modifier_sum),
            "using_long_saw" => $using_long_saw,
            "tool_name" => $tool_name,
            "long_saw" => $long_saw,
            "chainsaw" => $using_chainsaw ? $chainsaw : null,
            "axe" => $axe,
        ];
    }

    /**
     * Roll the chopping dice (+ Apprentice / Babe dice) for the player and apply the
     * results. Returns the next state.
     */
    public function performChoppingRoll(int $player_id): string
    {
        $info = $this->getChoppingRollInfo($player_id);
        $total_dice = $info["total_dice"];
        $using_long_saw = $info["using_long_saw"];
        $long_saw = $info["long_saw"];
        $chainsaw = $info["chainsaw"];
        $axe = $info["axe"];
        $did_chopping_roll = false;
        $axe_def = $axe ? $this->jack_cards[intval($axe["card_type_arg"])] : null;

        $dice_results = [];
        $chops = 0;
        $breaks = 0;
        $misses = 0;
        for ($i = 0; $i < $total_dice; $i++) {
            $die = bga_rand(1, 6);
            $dice_results[] = $die;
            if ($die <= 2) {
                $breaks++;
            } elseif ($die == 3) {
                $misses++;
            } else {
                $chops++;
            }
        }

        // Axe break / chainsaw break / Long Saw failure
        $axe_broke = false;
        $chainsaw_broke = false;
        $long_saw_failed = false;
        if ($chainsaw) {
            // The chainsaw is used instead of the axe, and breaks like one
            $did_chopping_roll = true;
            $chainsaw_broke =
                $breaks >= $this->game_constants["axe_break_threshold"];
        } elseif ($using_long_saw) {
            $did_chopping_roll = true;
            if (
                $breaks + $misses >=
                $this->game_constants["long_saw_break_threshold"]
            ) {
                $long_saw_failed = true;
            }
        } elseif ($axe) {
            $did_chopping_roll = true;
            if ($breaks >= $this->game_constants["axe_break_threshold"]) {
                if (!empty($axe_def["unbreakable"])) {
                    $this->bga->notify->all(
                        "axeBreakFailed",
                        clienttranslate(
                            '${player_name}\'s ${card_name} cannot be broken!',
                        ),
                        [
                            "player_id" => $player_id,
                            "card_name" => $axe_def["name"],
                            "i18n" => ["card_name"],
                        ],
                    );
                } else {
                    $axe_broke = true;
                }
            }
        }

        // Give Me a Hand: one chop of a real roll goes to another player's tree
        $rolled_chops = $chops;
        $chops_given = $did_chopping_roll
            ? $this->giveChops($player_id, $chops)
            : [];

        // Apply chops to active tree
        $tree = $this->getObjectFromDB(
            "SELECT tree_id, chop_count, chops_required FROM active_tree WHERE player_id = $player_id",
        );
        $new_chop_count = 0;
        if ($tree) {
            $new_chop_count = min(
                intval($tree["chop_count"]) + $chops,
                intval($tree["chops_required"]),
            );
            if ($chops > 0) {
                $this->DbQuery(
                    "UPDATE active_tree SET chop_count = $new_chop_count WHERE tree_id = " .
                        $tree["tree_id"],
                );
            }
        }
        if ($rolled_chops > 0) {
            $this->bga->playerStats->inc("chops_rolled", $rolled_chops, $player_id);
        }

        // Apprentice / Babe dice: rolled separately, a 4-6 is a chop, and they
        // never count towards a break. Plus/minus cards do not apply to them.
        $helper_rolls = [];
        foreach ($this->getHelpers($player_id) as $helper_id => $nb_dice) {
            $faces = [];
            $helper_chops = 0;
            for ($i = 0; $i < $nb_dice; $i++) {
                $die = bga_rand(1, 6);
                $faces[] = $die;
                if ($die >= 4) {
                    $helper_chops++;
                }
            }
            if ($helper_chops > 0 && $tree) {
                $this->bga->playerStats->inc("chops_rolled", $helper_chops, $player_id);
                $new_chop_count = min(
                    $new_chop_count + $helper_chops,
                    intval($tree["chops_required"]),
                );
                $this->DbQuery(
                    "UPDATE active_tree SET chop_count = $new_chop_count WHERE tree_id = " .
                        $tree["tree_id"],
                );
            }
            $helper_rolls[] = [$helper_id, $faces, $helper_chops, $new_chop_count];
        }

        // With no dice (only an Apprentice, or penalties down to 0) there is
        // nothing to report for the main roll; the client still needs the data.
        $this->bga->notify->all(
            "choppingRoll",
            $total_dice > 0
                ? clienttranslate(
                    '${player_name} rolls ${dice_faces} (Chops: ${chops}, Breaks: ${breaks}, Misses: ${misses})',
                )
                : "",
            [
                "player_id" => $player_id,
                "dice_results" => $dice_results,
                // Plain-text fallback; the client draws the dice (bgaFormatText)
                "dice_faces" => implode(" ", $dice_results),
                "chops" => $rolled_chops, // as rolled; chopGiven reports any given away
                "breaks" => $breaks,
                "misses" => $misses,
                "total_dice" => $total_dice,
                "new_chop_count" => $new_chop_count,
                "using_long_saw" => $using_long_saw,
                "axe_broke" => $axe_broke,
                "chainsaw_broke" => $chainsaw_broke,
                "long_saw_failed" => $long_saw_failed,
            ],
        );

        $this->sendChopsGiven($chops_given);

        foreach ($helper_rolls as [$helper_id, $faces, $helper_chops, $chop_count]) {
            if ($helper_id === self::CARD_APPRENTICE) {
                $this->bga->notify->all(
                    "apprenticeRoll",
                    clienttranslate(
                        '${player_name}\'s Apprentice rolls ${die_result}: ${result_text}',
                    ),
                    [
                        "player_id" => $player_id,
                        "die_result" => $faces[0],
                        "is_chop" => $helper_chops,
                        "result_text" => $helper_chops
                            ? clienttranslate("a chop!")
                            : clienttranslate("no chop"),
                        "i18n" => ["result_text"],
                        "new_chop_count" => $chop_count,
                    ],
                );
            } else {
                $this->bga->notify->all(
                    "helperRoll",
                    clienttranslate(
                        '${player_name}\'s ${card_name} rolls ${helper_faces} (Chops: ${chops})',
                    ),
                    [
                        "player_id" => $player_id,
                        "card_name" => $this->jack_cards[$helper_id]["name"],
                        "i18n" => ["card_name"],
                        "card_type_arg" => $helper_id,
                        // Plain-text fallback; the client draws the dice
                        "helper_faces" => implode(" ", $faces),
                        "dice_results" => $faces,
                        "chops" => $helper_chops,
                        "new_chop_count" => $chop_count,
                    ],
                );
            }
        }

        if ($axe_broke) {
            $this->DbQuery(
                "DELETE FROM player_equipment WHERE equipment_id = " .
                    $axe["equipment_id"],
            );
            $this->toDiscardPile($axe["card_id"]);
            $this->bga->playerStats->inc("axes_broken", 1, $player_id);
            $this->bga->notify->all(
                "equipmentDiscarded",
                clienttranslate('${player_name}\'s axe breaks!'),
                [
                    "player_id" => $player_id,
                    "card_id" => $axe["card_id"],
                    "card_type_arg" => $axe_def["id"],
                ],
            );
        }

        if ($chainsaw_broke) {
            $this->DbQuery(
                "DELETE FROM player_equipment WHERE equipment_id = " .
                    $chainsaw["equipment_id"],
            );
            $this->toDiscardPile($chainsaw["card_id"]);
            $this->bga->notify->all(
                "equipmentDiscarded",
                clienttranslate('${player_name}\'s chainsaw breaks!'),
                [
                    "player_id" => $player_id,
                    "card_id" => $chainsaw["card_id"],
                    "card_type_arg" => self::CARD_CHAINSAW_CARVING,
                ],
            );
        }

        if ($long_saw_failed) {
            $this->passLongSaw($player_id, $long_saw);
        }

        // Non-persistent modifiers only last until a real chopping roll
        if ($did_chopping_roll) {
            $this->cleanupNonPersistentModifiers($player_id);
        }

        return CheckTreeComplete::class;
    }

    /**
     * Long Saw & Partner failed: pass it on (or discard it if the receiver
     * already has one).
     */
    private function passLongSaw(int $player_id, array $long_saw): void
    {
        // Play goes to the left, so the player "to your right" is the previous one.
        $next_player = (int) $this->getPlayerBefore($player_id);
        $this->DbQuery(
            "DELETE FROM player_help WHERE help_id = " . $long_saw["help_id"],
        );
        $existing = $this->getObjectFromDB(
            "SELECT help_id FROM player_help WHERE player_id = $next_player AND help_type = 'long_saw_and_partner'",
        );

        if (!$existing) {
            $this->DbQuery(
                "INSERT INTO player_help (player_id, card_id, help_type)
                 VALUES ($next_player, {$long_saw["card_id"]}, 'long_saw_and_partner')",
            );
            $this->cards->moveCard($long_saw["card_id"], "help", $next_player);
            $this->bga->notify->all(
                "helpStolen",
                clienttranslate(
                    '${original_owner_name}\'s Long Saw breaks! It passes to ${player_name}',
                ),
                [
                    "player_id" => $next_player,
                    "target_id" => $player_id,
                    "original_owner_name" => $this->getPlayerNameById(
                        $player_id,
                    ),
                    "card_id" => $long_saw["card_id"],
                    "card_type_arg" => self::CARD_LONG_SAW,
                    "help_type" => "long_saw_and_partner",
                ],
            );
        } else {
            $this->toDiscardPile($long_saw["card_id"]);
            $this->bga->notify->all(
                "helpDiscarded",
                clienttranslate(
                    '${player_name}\'s Long Saw breaks and is discarded!',
                ),
                [
                    "player_id" => $player_id,
                    "card_id" => $long_saw["card_id"],
                    "card_type_arg" => self::CARD_LONG_SAW,
                ],
            );
        }
    }

    /**
     * Remove non-persistent modifiers for a player and discard their cards.
     */
    function cleanupNonPersistentModifiers($player_id)
    {
        $modifiers = $this->getObjectListFromDB(
            "SELECT modifier_id, card_id FROM player_modifiers
             WHERE player_id = $player_id AND is_persistent = 0
             AND source_player_id IS NULL", // Give Me a Hand: see giveChops
        );

        foreach ($modifiers as $mod) {
            $card_def = $this->getCardDefinitionForCardId($mod["card_id"]);
            $this->DbQuery(
                "DELETE FROM player_modifiers WHERE modifier_id = " .
                    $mod["modifier_id"],
            );
            $this->toDiscardPile($mod["card_id"]);
            $this->bga->notify->all(
                "modifierRemoved",
                clienttranslate(
                    '${card_name} is discarded from ${player_name}',
                ),
                [
                    "player_id" => $player_id,
                    "card_name" => $card_def["name"],
                    "i18n" => ["card_name"],
                    "card_id" => $mod["card_id"],
                    "card_type_arg" => $card_def["id"],
                ],
            );
        }
    }

    //////////////////////////////////////////////////////////////////////////////
    //////////// End of turn (states CheckTreeComplete, NextPlayer)
    ////////////

    /**
     * If the active player's tree is complete, move it to their cut pile and
     * check for the win. Returns the next state.
     */
    public function checkTreeComplete(): string|int
    {
        $this->notifyDeckCounts(); // after the roll's breaks and cleanup

        // Every tree, not only the active player's: Give Me a Hand can
        // finish another player's tree during this roll.
        $active_id = (int) $this->getActivePlayerId();
        $this->completeTreeIfChopped($active_id);
        foreach ($this->getOpponentIds($active_id) as $pid) {
            $this->completeTreeIfChopped((int) $pid);
        }

        return $this->checkForWinner() ?? NextPlayer::class;
    }

    /** Move a fully chopped tree in play to its player's cut pile and score it. */
    private function completeTreeIfChopped(int $player_id): void
    {
        $tree = $this->getObjectFromDB(
            "SELECT * FROM active_tree WHERE player_id = $player_id",
        );
        if (!$tree || $tree["chop_count"] < $tree["chops_required"]) {
            return;
        }

        $max_order = $this->getUniqueValueFromDB(
            "SELECT MAX(cut_order) FROM cut_tree WHERE player_id = $player_id",
        );
        $cut_order = ($max_order ? (int) $max_order : 0) + 1;

        $this->DbQuery(
            "INSERT INTO cut_tree (player_id, card_id, tree_type, points_value, cut_order)
             VALUES ($player_id, {$tree["card_id"]}, '{$tree["tree_type"]}', {$tree["points_value"]}, $cut_order)",
        );
        $cut_tree_id = $this->DbGetLastId();
        $this->DbQuery("DELETE FROM active_tree WHERE tree_id = {$tree["tree_id"]}");
        $this->cards->moveCard($tree["card_id"], "treecut", $player_id);

        $this->bga->playerScore->inc($player_id, (int) $tree["points_value"]);
        $this->DbQuery(
            "UPDATE player SET player_current_tree_id = NULL WHERE player_id = $player_id",
        );

        $this->bga->playerStats->inc("trees_chopped", 1, $player_id);
        $this->bga->tableStats->inc("total_trees_chopped", 1);

        $card_type_arg = $this->getUniqueValueFromDB(
            "SELECT card_type_arg FROM card WHERE card_id = " . $tree["card_id"],
        );
        $tree_def = $this->tree_cards[$card_type_arg];
        $score = (int) $this->getUniqueValueFromDB(
            "SELECT player_score FROM player WHERE player_id = $player_id",
        );

        $this->bga->notify->all(
            "treeCompleted",
            clienttranslate(
                '${player_name} completes ${tree_name} for ${points} points!',
            ),
            [
                "player_id" => $player_id,
                "tree_name" => $tree_def["name"],
                "i18n" => ["tree_name"],
                "points" => $tree["points_value"],
                "tree_id" => $cut_tree_id,
                "card_type_arg" => $card_type_arg,
                "new_score" => $score,
            ],
        );
    }

    /**
     * End-of-game check after any scoring change (tree completed, Paul
     * Bunyan, Switch Tags). Any player, not only the active one, can reach
     * the winning score. Ties are broken by the number of trees cut.
     */
    public function checkForWinner(): ?int
    {
        $best = (int) $this->getUniqueValueFromDB(
            "SELECT MAX(player_score) FROM player",
        );
        if ($best < $this->game_constants["winning_score"]) {
            return null;
        }
        $trees_cut = $this->getCollectionFromDB(
            "SELECT player_id, COUNT(*) n FROM cut_tree GROUP BY player_id",
            true,
        );
        foreach (array_keys($this->loadPlayersBasicInfos()) as $player_id) {
            $this->bga->playerScoreAux->set(
                (int) $player_id,
                (int) ($trees_cut[$player_id] ?? 0),
            );
        }
        return self::ST_END_GAME;
    }

    /**
     * Activate the next player who is not skipping their turn. Players with
     * a pending skip lose this turn (flag cleared) and are passed over.
     */
    public function activateNextPlayer(): void
    {
        $player_count = count($this->loadPlayersBasicInfos());

        // At most one full lap: every skipped player has their flag cleared,
        // so the lap after that always finds a player.
        for ($i = 0; $i <= $player_count; $i++) {
            $next_player_id = (int) $this->activeNextPlayer();
            if (
                $next_player_id ===
                (int) $this->bga->globals->get(self::G_FIRST_PLAYER, 0)
            ) {
                $this->bga->tableStats->inc("rounds_played", 1);
            }

            $skip = (int) $this->getUniqueValueFromDB(
                "SELECT player_skip_next_turn FROM player WHERE player_id = $next_player_id",
            );
            if (!$skip) {
                $this->giveExtraTime($next_player_id);
                return;
            }

            $this->DbQuery(
                "UPDATE player SET player_skip_next_turn = 0 WHERE player_id = $next_player_id",
            );
            $this->bga->notify->all(
                "playerSkipped",
                clienttranslate('${player_name} skips their turn'),
                ["player_id" => $next_player_id],
            );
        }
    }

    ///////////////////////////////////////////////////////////////////////////////////:
    ////////// Studio debug functions (bug icon in the Studio debug toolbar)
    //////////

    /**
     * Put a Jack card into your hand, by card id from material.inc.php
     * (e.g. 31 = Babe). Takes a copy from the deck or discard pile, or makes
     * one when there is none (an expansion card at a base game table).
     */
    #[Debug(reload: true)]
    public function debug_giveCard(int $cardType)
    {
        if (!isset($this->jack_cards[$cardType])) {
            throw new UserException("No Jack card with id $cardType");
        }
        $player_id = (int) $this->getCurrentPlayerId();
        $card_id = $this->getUniqueValueFromDB(
            "SELECT card_id FROM card WHERE card_type = 'jack'
             AND card_type_arg = $cardType AND card_location IN ('deck', 'discard')
             LIMIT 1",
        );
        if ($card_id) {
            $this->cards->moveCard((int) $card_id, "hand", $player_id);
        } else {
            $this->cards->createCards(
                [["type" => "jack", "type_arg" => $cardType, "nbr" => 1]],
                "hand",
                $player_id,
            );
        }
        $this->notifyDeckCounts();
    }

    ///////////////////////////////////////////////////////////////////////////////////:
    ////////// DB upgrade
    //////////

    function upgradeTableDb($from_version)
    {
        // Not released yet: no in-progress tables to migrate.
    }
}
