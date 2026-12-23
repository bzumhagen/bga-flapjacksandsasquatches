/**
 *------
 * BGA framework: © Gregory Isabelli <gisabelli@boardgamearena.com> & Emmanuel Colin <ecolin@boardgamearena.com>
 * FlapjacksAndSasquatches implementation : © Benjamin Zumhagen bzumhagen@gmail.com
 *
 * This code has been produced on the BGA studio platform for use on http://boardgamearena.com.
 * See http://en.boardgamearena.com/#!doc/Studio for more information.
 * -----
 *
 * Game.js
 *
 * FlapjacksAndSasquatches user interface script (modern ESM pattern)
 */

const [Counter] = await importDojoLibs(["ebg/counter"]);
const BgaAnimations = await importEsmLib("bga-animations", "1.x");
const BgaCards = await importEsmLib("bga-cards", "1.x");
const BgaDice = await importEsmLib("bga-dice", "1.x");

export class Game {
  constructor(bga) {
    this.bga = bga;


    // Card dimensions (display size - actual sprites are 358.44 x 500)
    this.cardWidth = 120;
    this.cardHeight = 167;

    // Stock objects for different card areas
    this.playerHand = null;
    this.inPlayStocks = {};
    this.cutPileStocks = {};
    this.bonusStocks = {}; // Speed Climb cards won (Side of Bacon)
    this.treeStocks = {};
    this.chopTokenStocks = {};

    // Track current game state

    // Animation manager
    this.animationManager = new BgaAnimations.Manager({
      animationsActive: () => this.bga.gameui.bgaAnimationsActive(),
    });

    // Dice managers: the type is the CSS class that picks the face sprites
    this.chopDiceManager = new BgaDice.Manager({
      animationManager: this.animationManager,
      type: "fj-chop-die",
    });
    this.apprenticeDiceManager = new BgaDice.Manager({
      animationManager: this.animationManager,
      type: "fj-apprentice-die",
    });
    // Contest dice (Side of Bacon) show plain numbers
    this.contestDiceManager = new BgaDice.Manager({
      animationManager: this.animationManager,
      type: "fj-number-die",
    });
  }

  setup(gamedatas) {
    // Store game data
    this.gamedatas = gamedatas;

    // Create card managers (needs gamedatas for sprite lookups)
    this.jackCardManager = new BgaCards.Manager({
      animationManager: this.animationManager,
      type: "fj-jack-card",
      cardWidth: this.cardWidth,
      cardHeight: this.cardHeight,
      cardBorderRadius: "5px",
      getId: (card) => card.id,
      isCardVisible: (card) => !!card.card_type_arg,
      setupDiv: (card, div) => {
        div.classList.add("fj-jack-card");
      },
      setupFrontDiv: (card, div) => {
        var cardDef = this.gamedatas.jackCards[card.card_type_arg];
        if (!cardDef) return;
        div.style.cssText += this.jackSpriteStyle(cardDef);
        this.setCardTooltip(div, "jack_" + card.id, this.getJackTooltip(cardDef));
      },
      setupBackDiv: (card, div) => {
        div.style.backgroundImage =
          "url(" + g_gamethemeurl + "img/red_cards.jpg)";
        div.style.backgroundPosition = "100% 0%";
        div.style.backgroundSize = "900% auto";
      },
    });

    this.treeCardManager = new BgaCards.Manager({
      animationManager: this.animationManager,
      type: "fj-tree-card",
      cardWidth: this.cardWidth,
      cardHeight: this.cardHeight,
      cardBorderRadius: "5px",
      getId: (card) => card.id,
      isCardVisible: (card) => !!card.card_type_arg,
      setupDiv: (card, div) => {
        div.classList.add("fj-tree-card");
      },
      setupFrontDiv: (card, div) => {
        var treeDef = this.gamedatas.treeCards[card.card_type_arg];
        if (!treeDef) return;
        div.style.cssText += this.treeSpriteStyle(treeDef);
        this.setCardTooltip(div, "tree_" + card.id, this.getTreeTooltip(treeDef));
      },
      setupBackDiv: (card, div) => {
        div.style.backgroundImage =
          "url(" + g_gamethemeurl + "img/tree_cards.jpg)";
        div.style.backgroundPosition = "100% 100%";
        div.style.backgroundSize = "400% auto";
      },
    });

    // Chop token manager (small green circles with "Chop" text)
    this.chopTokenManager = new BgaCards.Manager({
      animationManager: this.animationManager,
      type: "fj-chop-token",
      cardWidth: 28,
      cardHeight: 28,
      cardBorderRadius: "50%",
      getId: (token) => token.id,
      isCardVisible: () => true,
      setupDiv: (token, div) => {
        div.classList.add("fj-chop-token");
      },
      setupFrontDiv: (token, div) => {
        div.textContent = _("Chop");
      },
    });

    // Build main game area HTML — separate current player from opponents
    var myAreaHtml = "";
    var opponentAreasHtml = "";
    var currentPlayerId = this.bga.players.getCurrentPlayerId();

    var buildPlayerAreaHtml = (player_id, player, extraClass) => {
      return (
        '<div id="fj_player_' +
        player_id +
        '_area" class="fj_player_area whiteblock' +
        (extraClass ? " " + extraClass : "") +
        '">' +
        '<div class="fj_playertablename" style="color:#' +
        player.color +
        '">' +
        player.name +
        '<span id="fj_skip_indicator_' +
        player_id +
        '" class="fj_skip_turn_indicator"></span>' +
        "</div>" +
        '<div class="fj_player_play_area">' +
        '<div class="fj_card_area_wrap fj_tree_area_wrap">' +
        '<div class="fj_card_area_label">' +
        _("Active Tree") +
        "</div>" +
        '<div class="fj_tree_area" id="fj_tree_area_' +
        player_id +
        '">' +
        '<div class="fj_tree_card_slot" id="fj_tree_card_slot_' +
        player_id +
        '"></div>' +
        '<div class="fj_chop_token_container" id="fj_chop_tokens_' +
        player_id +
        '"></div>' +
        "</div>" +
        "</div>" +
        '<div class="fj_card_area_wrap">' +
        '<div class="fj_card_area_label">' +
        _("In Play") +
        "</div>" +
        '<div class="fj_in_play_area" id="fj_in_play_area_' +
        player_id +
        '"></div>' +
        "</div>" +
        '<div class="fj_card_area_wrap fj_cut_pile_wrap">' +
        '<div class="fj_card_area_label">' +
        _("Cut Trees") +
        "</div>" +
        '<div class="fj_cut_pile_row">' +
        '<div class="fj_cut_pile" id="fj_cut_pile_' +
        player_id +
        '"></div>' +
        '<div class="fj_bonus_pile" id="fj_bonus_pile_' +
        player_id +
        '"></div>' +
        "</div>" +
        "</div>" +
        "</div>" +
        "</div>"
      );
    };

    // U3: areas in turn order, starting with the current player
    var order = (gamedatas.playerorder || Object.keys(gamedatas.players)).map(
      String,
    );
    for (var k = 0; k < order.length; k++) {
      var player_id = order[k];
      var player = gamedatas.players[player_id];
      if (!player) continue;
      if (player_id == currentPlayerId) {
        myAreaHtml = buildPlayerAreaHtml(
          player_id,
          player,
          "fj_my_player_area",
        );
      } else {
        opponentAreasHtml += buildPlayerAreaHtml(player_id, player, "");
      }
    }

    var html =
      '<div id="flapjacksandsasquatches_game_area">' +
      '<div id="fj_center_area" class="whiteblock">' +
      '<div id="fj_decks_group">' +
      '<div id="fj_tree_deck" class="fj_deck" data-label="' + _("Trees") + '"></div>' +
      '<div id="fj_jack_deck" class="fj_deck" data-label="' + _("Cards") + '"></div>' +
      '<div id="fj_discard_pile" class="fj_deck" data-label="' + _("Discard") + '"></div>' +
      "</div>" +
      '<div id="fj_pending_wrap">' +
      '<div class="fj_card_area_label">' +
      _("Being played") +
      "</div>" +
      '<div id="fj_pending_slot"></div>' +
      "</div>" +
      '<div id="fj_roll_slot"></div>' +
      "</div>" +
      '<div id="fj_table_columns">' +
      '<div id="fj_my_area">' +
      myAreaHtml +
      // Spectators have no hand: keep the stock (code expects it) but hide it
      '<div id="fj_myhand_wrap" class="whiteblock"' +
      (this.bga.gameui.isSpectator ? ' style="display:none"' : "") +
      ">" +
      "<h3>" +
      _("My hand") +
      "</h3>" +
      '<div id="fj_myhand"></div>' +
      "</div>" +
      "</div>" +
      '<div id="fj_opponent_areas">' +
      opponentAreasHtml +
      "</div>" +
      "</div>" +
      "</div>";

    this.bga.gameArea.getElement().insertAdjacentHTML("beforeend", html);

    // Event delegation for switch tags tree selection
    $("flapjacksandsasquatches_game_area").addEventListener("click", (evt) => {
      var cardEl = evt.target.closest(".fj-tree-card.fj_selectable");
      if (!cardEl || !cardEl.dataset.switchSide) return;
      var cutTreeId = cardEl.id.replace("fj-tree-card-", "");
      this.onSelectSwitchTree(cardEl.dataset.switchSide, cutTreeId);
    });

    // Event delegation for player area clicks (target selection)
    $("fj_opponent_areas").addEventListener("click", (evt) => {
      var playerArea = evt.target.closest(".fj_player_area.fj_selectable");
      if (!playerArea) return;
      if (!this.bga.actions.checkAction("actSelectTarget", true)) return;
      evt.preventDefault();
      evt.stopPropagation();
      var target_id = playerArea.id.replace("fj_player_", "").replace("_area", "");
      this.bga.actions.performAction("actSelectTarget", {
        target_id: target_id,
      });
    });

    // Setup player boards and per-player stocks
    for (var player_id in gamedatas.players) {
      var player = gamedatas.players[player_id];

      // Setup score counter for this player
      this["scoreCounter_" + player_id] = new Counter();
      this["scoreCounter_" + player_id].create("player_score_" + player_id);
      this["scoreCounter_" + player_id].setValue(player.score);

      // U6: hand size, active tree progress and skip status on the panel
      this.bga.playerPanels.getElement(Number(player_id)).insertAdjacentHTML(
        "beforeend",
        '<div class="fj_panel">' +
          '<span class="fj_panel_item" id="fj_hand_' + player_id + '">' +
          '<span class="fj_icon_card"></span>' +
          '<span id="fj_hand_count_' + player_id + '">0</span></span>' +
          '<span class="fj_panel_item" id="fj_tree_' + player_id + '">' +
          '<span class="fj_icon_tree">&#127794;</span>' +
          '<span id="fj_tree_progress_' + player_id + '">-</span></span>' +
          '<span class="fj_panel_skip" id="fj_skip_' + player_id + '">' +
          _("Skips next turn") +
          "</span></div>",
      );
      this.bga.gameui.addTooltip("fj_hand_" + player_id, _("Cards in hand"), "");
      this.bga.gameui.addTooltip(
        "fj_tree_" + player_id,
        _("Active tree: chops so far / chops needed"),
        "",
      );
      this.setHandCount(player_id, (gamedatas.handCounts || {})[player_id] || 0);

      // Show skip turn indicator if applicable
      if (player.skipNextTurn == 1) {
        this.setSkipTurnIndicator(player_id, true);
      }

      // Create per-player card stocks
      this.inPlayStocks[player_id] = new BgaCards.LineStock(
        this.jackCardManager,
        $("fj_in_play_area_" + player_id),
        {
          sort: (a, b) => {
            var defA = this.gamedatas.jackCards[a.card_type_arg];
            var defB = this.gamedatas.jackCards[b.card_type_arg];
            var typeWeights = { equipment: 1, help: 2, plus_minus: 3 };
            // Contest prizes in play: the chainsaw is equipment, Axe Throw a +2;
            // an action waiting in play (Give Me a Hand) sits with the +/- cards
            var role = (def) =>
              def && def.type === "contest"
                ? def.subtype ? "equipment" : "plus_minus"
                : def && def.type === "action" ? "plus_minus" : def && def.type;
            var tA = typeWeights[role(defA)] || 0;
            var tB = typeWeights[role(defB)] || 0;
            if (tA !== tB) return tA - tB;
            // The chopping tool (axe or chainsaw) always first
            var isTool = (def) => def && (def.subtype === "axe" || def.subtype === "chainsaw");
            var axeA = isTool(defA) ? 0 : 1;
            var axeB = isTool(defB) ? 0 : 1;
            if (axeA !== axeB) return axeA - axeB;
            // Within same group, sort by card id (play order)
            return Number(a.id) - Number(b.id);
          },
        },
      );
      this.cutPileStocks[player_id] = new BgaCards.LineStock(
        this.treeCardManager,
        $("fj_cut_pile_" + player_id),
      );
      this.bonusStocks[player_id] = new BgaCards.LineStock(
        this.jackCardManager,
        $("fj_bonus_pile_" + player_id),
      );

      // Active tree stock (one card at a time)
      this.treeStocks[player_id] = new BgaCards.LineStock(
        this.treeCardManager,
        $("fj_tree_card_slot_" + player_id),
      );

      // Chop token stock overlaid on tree card via grid
      this.chopTokenStocks[player_id] = new BgaCards.LineStock(
        this.chopTokenManager,
        $("fj_chop_tokens_" + player_id),
      );
    }

    // Setup player hand
    this.playerHand = new BgaCards.HandStock(
      this.jackCardManager,
      $("fj_myhand"),
      {
        cardOverlap: 6, // percent of a card width; the default 25 hides names
        sort: (a, b) => {
          var typeWeights = {
            equipment: 100,
            plus_minus: 200,
            help: 300,
            action: 400,
            contest: 450,
            sasquatch: 500,
            reaction: 600,
          };
          var defA = this.gamedatas.jackCards[a.card_type_arg];
          var defB = this.gamedatas.jackCards[b.card_type_arg];
          var wA =
            (defA ? typeWeights[defA.type] || 0 : 0) + Number(a.card_type_arg);
          var wB =
            (defB ? typeWeights[defB.type] || 0 : 0) + Number(b.card_type_arg);
          return wA - wB;
        },
      },
    );
    this.playerHand.onSelectionChange = () => {
      this.onPlayerHandSelectionChanged();
    };

    // Setup deck components
    this.jackDeck = new BgaCards.Deck(this.jackCardManager, $("fj_jack_deck"), {
      cardNumber: gamedatas.jackDeckCount || 0,
    });
    this.treeDeck = new BgaCards.Deck(this.treeCardManager, $("fj_tree_deck"), {
      cardNumber: gamedatas.treeDeckCount || 0,
    });
    this.discardPile = new BgaCards.Deck(
      this.jackCardManager,
      $("fj_discard_pile"),
      { cardNumber: gamedatas.discardCount || 0 },
    );

    // U5: a played card waits here until it resolves or is blocked
    this.pendingStock = new BgaCards.LineStock(
      this.jackCardManager,
      $("fj_pending_slot"),
    );
    if (gamedatas.pendingCard) {
      this.pendingStock.addCard({
        id: gamedatas.pendingCard.id,
        card_type_arg: gamedatas.pendingCard.type_arg,
      });
    }

    this.bga.gameui.addTooltip("fj_tree_deck", _("Tree deck"), "");
    this.bga.gameui.addTooltip("fj_jack_deck", _("Draw pile"), "");
    this.bga.gameui.addTooltip("fj_discard_pile", _("Discard pile"), "");

    // Show top discard card if available
    if (gamedatas.topDiscard) {
      this.discardPile.addCard({
        id: gamedatas.topDiscard.id,
        card_type_arg: gamedatas.topDiscard.type_arg,
      });
    }

    // Display initial game state
    this.updateDisplay(gamedatas);

    // Setup game notifications
    this.setupNotifications();

  }

  updateDisplay(gamedatas) {
    if (gamedatas.hand) {
      for (var i in gamedatas.hand) {
        var card = gamedatas.hand[i];
        this.playerHand.addCard({
          id: card.id,
          card_type_arg: card.type_arg,
        });
      }
    }

    if (gamedatas.activeTrees) {
      for (var i in gamedatas.activeTrees) {
        var activeTree = gamedatas.activeTrees[i];
        var tree = {
          card_id: activeTree.card_id,
          card_type_arg: activeTree.card_type_arg,
          chops_current: parseInt(activeTree.chop_count) || 0,
          chops_required: parseInt(activeTree.chops_required) || 0,
        };
        this.displayTree(activeTree.player_id, tree);
      }
    }

    if (gamedatas.equipment) {
      for (var i in gamedatas.equipment) {
        var eq = gamedatas.equipment[i];
        this.inPlayStocks[eq.player_id].addCard({
          id: eq.card_id,
          card_type_arg: eq.card_type_arg,
        });
      }
    }

    if (gamedatas.helpCards) {
      for (var i in gamedatas.helpCards) {
        var h = gamedatas.helpCards[i];
        this.inPlayStocks[h.player_id].addCard({
          id: h.card_id,
          card_type_arg: h.card_type_arg,
        });
      }
    }

    if (gamedatas.modifiers) {
      for (var i in gamedatas.modifiers) {
        var m = gamedatas.modifiers[i];
        this.inPlayStocks[m.player_id].addCard({
          id: m.card_id,
          card_type_arg: m.card_type_arg,
        });
      }
    }

    if (gamedatas.cutTrees) {
      for (var i in gamedatas.cutTrees) {
        var ct = gamedatas.cutTrees[i];
        this.cutPileStocks[ct.player_id].addCard({
          id: ct.cut_tree_id,
          card_type_arg: ct.card_type_arg,
        });
      }
    }

    for (var b of gamedatas.bonusCards || []) {
      this.bonusStocks[b.player_id].addCard({
        id: b.card_id,
        card_type_arg: b.card_type_arg,
      });
    }
  }

  displayTree(player_id, tree, animationSettings) {
    if (!this.treeStocks[player_id]) return;

    // Clear existing tree card and tokens
    this.treeStocks[player_id].removeAll();
    this.chopTokenStocks[player_id].removeAll();

    var card = { id: tree.card_id, card_type_arg: tree.card_type_arg };
    this.treeStocks[player_id].addCard(card, animationSettings);

    // Add chop tokens for current progress
    if (tree.chops_current > 0) {
      this.updateChopProgress(player_id, tree.chops_current);
    }
    this.updatePanelTree(player_id);
  }

  /**
   * Add chop tokens up to the given count. Resolves once the tokens are in
   * place, so a following tree completion can't clear the stock while a
   * token is still animating in (which would leave it orphaned).
   */
  async updateChopProgress(player_id, chops) {
    var stock = this.chopTokenStocks[player_id];
    if (!stock) return;

    var currentCount = stock.getCards().length;

    var additions = [];
    for (var i = currentCount + 1; i <= chops; i++) {
      additions.push(stock.addCard({ id: player_id + "_chop_" + i }));
    }
    this.updatePanelTree(player_id);
    await Promise.all(additions);
  }

  ///////////////////////////////////////////////////
  //// Card sprites and tooltips (U1)

  jackSpriteStyle(cardDef) {
    var pos = cardDef.sprite_position || 0;
    return (
      "background-image:url(" + g_gamethemeurl + "img/red_cards.jpg);" +
      "background-position:" + ((pos % 9) * 100) / 8 + "% " +
      (Math.floor(pos / 9) * 100) / 4 + "%;" +
      "background-size:900% auto;"
    );
  }

  treeSpriteStyle(treeDef) {
    var pos = treeDef.sprite_position || 0;
    return (
      "background-image:url(" + g_gamethemeurl + "img/tree_cards.jpg);" +
      "background-position:" + ((pos % 4) * 100) / 3 + "% " +
      Math.floor(pos / 4) * 100 + "%;" +
      "background-size:400% auto;"
    );
  }

  setCardTooltip(div, key, html) {
    if (!div.id) div.id = "fj_front_" + key;
    this.bga.gameui.addTooltipHtml(div.id, html, 400);
  }

  getJackTooltip(cardDef) {
    var types = {
      equipment: _("Equipment"),
      plus_minus: _("Plus/Minus"),
      help: _("Help"),
      action: _("Action"),
      sasquatch: _("Sasquatch"),
      reaction: _("Reaction"),
      contest: _("Contest"),
    };
    return (
      '<div class="fj_tooltip">' +
      '<div class="fj_tooltip_card" style="' + this.jackSpriteStyle(cardDef) + '"></div>' +
      '<div class="fj_tooltip_text"><b>' + _(cardDef.name) + "</b>" +
      '<div class="fj_tooltip_type">' + (types[cardDef.type] || "") + "</div>" +
      (cardDef.tooltip ? "<p>" + _(cardDef.tooltip) + "</p>" : "") +
      "</div></div>"
    );
  }

  getTreeTooltip(treeDef) {
    return (
      '<div class="fj_tooltip">' +
      '<div class="fj_tooltip_card" style="' + this.treeSpriteStyle(treeDef) + '"></div>' +
      '<div class="fj_tooltip_text"><b>' + _(treeDef.name) + "</b>" +
      "<p>" + _("Chops needed:") + " " + treeDef.chops_required + "<br>" +
      _("Points:") + " " + treeDef.points + "</p>" +
      "</div></div>"
    );
  }

  ///////////////////////////////////////////////////
  //// Player panels (U6) and the active player (U3)

  setHandCount(player_id, count) {
    var el = $("fj_hand_count_" + player_id);
    if (el) el.textContent = Math.max(0, count);
  }

  addHandCount(player_id, delta) {
    var el = $("fj_hand_count_" + player_id);
    if (el) this.setHandCount(player_id, (parseInt(el.textContent) || 0) + delta);
  }

  updatePanelTree(player_id) {
    var el = $("fj_tree_progress_" + player_id);
    if (!el || !this.treeStocks[player_id]) return;
    var tree = this.treeStocks[player_id].getCards()[0];
    var def = tree && this.gamedatas.treeCards[tree.card_type_arg];
    el.textContent = def
      ? this.chopTokenStocks[player_id].getCards().length + "/" + def.chops_required
      : "-";
  }

  highlightActivePlayer(player_id) {
    document
      .querySelectorAll(".fj_player_area.fj_active_turn")
      .forEach((el) => el.classList.remove("fj_active_turn"));
    var area = $("fj_player_" + player_id + "_area");
    if (area) area.classList.add("fj_active_turn");
  }

  /** The stock a card is currently shown in (pending slot or my hand). */
  sourceStockFor(card_id) {
    if (this.pendingStock && this.pendingStock.getCards().some((c) => c.id == card_id)) {
      return this.pendingStock;
    }
    if (this.playerHand && this.playerHand.getCards().some((c) => c.id == card_id)) {
      return this.playerHand;
    }
    return undefined;
  }

  /** Move the card in the pending slot (if it is this one) to the discard pile. */
  async discardPendingCard(card_id, card_type_arg) {
    if (!this.pendingStock.getCards().some((c) => c.id == card_id)) return;
    await this.discardPile.addCard(
      { id: card_id, card_type_arg: card_type_arg },
      { fromStock: this.pendingStock },
    );
  }

  setSkipTurnIndicator(player_id, active) {
    var panelSkip = $("fj_skip_" + player_id);
    if (panelSkip) panelSkip.classList.toggle("fj_active", !!active);
    var indicator = $("fj_skip_indicator_" + player_id);

    if (!indicator) return;
    if (active) {
      indicator.innerHTML = _("Skips Next Turn");
      indicator.classList.add("fj_active");
    } else {
      indicator.classList.remove("fj_active");
    }
  }

  ///////////////////////////////////////////////////
  //// Game & client states

  onEnteringState(stateName, args) {
    if (args && args.active_player) {
      this.highlightActivePlayer(args.active_player);
    }

    switch (stateName) {
      case "playerTurn":
        this.onEnteringPlayerTurn(args.args);
        break;

      case "selectTarget":
        this.onEnteringSelectTarget(args.args);
        break;

      case "reactionWindow":
        this.onEnteringReactionWindow(args.args);
        break;

      case "selectTreesToSwitch":
        this.onEnteringSelectTreesToSwitch(args.args);
        break;

      case "chooseCardToTake":
        this.onEnteringChooseCardToTake(args.args);
        break;
    }
  }

  /** U9: highlight the target's cards that can be taken. */
  onEnteringChooseCardToTake(args) {
    if (!this.bga.players.isCurrentPlayerActive()) return;
    var stock = this.inPlayStocks[args.target_id];
    (args.cards || []).forEach((c) => {
      var el = stock && stock.getCardElement({ id: String(c.card_id) });
      if (el) el.classList.add("fj_choosable");
    });
  }

  onEnteringPlayerTurn(args) {
    // Safety net: nothing is pending at the start of a turn
    if (this.pendingStock) this.pendingStock.removeAll();

    if (!this.bga.players.isCurrentPlayerActive()) return;

    // Private args: { playableCardIds, canDiscard }
    var priv = (args && args._private) || {};
    this.playableCardIds = (priv.playableCardIds || []).map(String);
    this.canDiscard = !!priv.canDiscard;

    if (this.playerHand) {
      this.playerHand.setSelectionMode("single");
      if (!this.canDiscard) {
        // Only the cards that can be played now are selectable
        var playable = this.playerHand
          .getCards()
          .filter((c) => this.playableCardIds.indexOf(String(c.id)) !== -1);
        this.playerHand.setSelectableCards(playable);
      }
    }
    if (this.canDiscard) {
      this.bga.statusBar.setTitle(
        _("${you} cannot play any card: you must discard one"),
      );
    }
  }

  onEnteringSelectTarget(args) {
    if (!this.bga.players.isCurrentPlayerActive()) return;

    var validTargets = args.valid_targets || [];
    for (var i = 0; i < validTargets.length; i++) {
      var pid = validTargets[i];
      var playerArea = $("fj_player_" + pid + "_area");
      if (playerArea) {
        playerArea.classList.add("fj_selectable");
      }
    }
  }

  onEnteringSelectTreesToSwitch(args) {
    if (!this.bga.players.isCurrentPlayerActive()) return;

    this.switchTagsSelection = { myTreeId: null, targetTreeId: null };
    this._switchTagsMyIds = {};
    this._switchTagsTargetIds = {};

    var myTrees = args.my_trees || [];
    for (var i = 0; i < myTrees.length; i++) {
      var tree = myTrees[i];
      var el = document.getElementById("fj-tree-card-" + tree.cut_tree_id);
      if (el) {
        el.classList.add("fj_selectable");
        el.dataset.switchSide = "my";
        this._switchTagsMyIds[tree.cut_tree_id] = true;
      }
    }

    var targetTrees = args.target_trees || [];
    for (var i = 0; i < targetTrees.length; i++) {
      var tree = targetTrees[i];
      var el = document.getElementById("fj-tree-card-" + tree.cut_tree_id);
      if (el) {
        el.classList.add("fj_selectable");
        el.dataset.switchSide = "target";
        this._switchTagsTargetIds[tree.cut_tree_id] = true;
      }
    }
  }

  onSelectSwitchTree(side, cutTreeId) {
    if (!this.bga.actions.checkAction("actSelectTreesToSwitch", true)) return;

    var prevId =
      side === "my"
        ? this.switchTagsSelection.myTreeId
        : this.switchTagsSelection.targetTreeId;
    if (prevId) {
      var prevEl = document.getElementById("fj-tree-card-" + prevId);
      if (prevEl) prevEl.classList.remove("fj_selected");
    }

    if (side === "my") {
      this.switchTagsSelection.myTreeId = cutTreeId;
    } else {
      this.switchTagsSelection.targetTreeId = cutTreeId;
    }

    var el = document.getElementById("fj-tree-card-" + cutTreeId);
    if (el) el.classList.add("fj_selected");

    var btn = $("button_confirm_switch");
    if (btn) {
      if (
        this.switchTagsSelection.myTreeId &&
        this.switchTagsSelection.targetTreeId
      ) {
        btn.classList.remove("disabled");
      } else {
        btn.classList.add("disabled");
      }
    }
  }

  onConfirmSwitchTags() {
    if (!this.bga.actions.checkAction("actSelectTreesToSwitch")) return;

    if (
      !this.switchTagsSelection.myTreeId ||
      !this.switchTagsSelection.targetTreeId
    ) {
      this.bga.dialogs.showMessage(
        _("You must select one tree from each cut pile"),
        "error",
      );
      return;
    }

    this.bga.actions.performAction("actSelectTreesToSwitch", {
      my_cut_tree_id: this.switchTagsSelection.myTreeId,
      target_cut_tree_id: this.switchTagsSelection.targetTreeId,
    });
  }

  onEnteringReactionWindow(args) {
    if (args.target_id == this.bga.players.getCurrentPlayerId()) {
      args.target_desc = _(" on you");
    }

    if (!this.bga.actions.checkPossibleActions("actPlayReaction")) return;

    // Decision 2: only cards that can block this one are selectable
    var priv = args._private || {};
    this.reactionCardIds = (priv.reactionCardIds || []).map(String);
    if (this.playerHand && this.reactionCardIds.length > 0) {
      this.playerHand.setSelectionMode("single");
      this.playerHand.setSelectableCards(
        this.playerHand
          .getCards()
          .filter((c) => this.reactionCardIds.indexOf(String(c.id)) !== -1),
      );
    }
  }

  /**
   * Show a chopping roll to every player. The area stays until the next roll
   * replaces it, so players can still read the last result.
   */
  async showChoppingRoll(args) {
    var existing = $("fj_chop_roll_area");
    if (existing) existing.remove();
    this.chopDiceStock = null;
    this.apprenticeDiceStock = null;

    var html = '<div id="fj_chop_roll_area" class="fj_chop_roll_results">';
    var roller = this.gamedatas.players[args.player_id];
    var rollerName = roller
      ? '<span style="color:#' + roller.color + '">' + roller.name + "</span>"
      : "";
    html +=
      "<h3>" +
      _("${player_name}'s chopping roll").replace("${player_name}", rollerName) +
      "</h3>";
    html += '<div id="fj_chop_dice_stock" class="fj_dice_row"></div>';
    html += '<div id="fj_apprentice_dice_stock"></div>';
    if (args.total_dice > 0) {
      html +=
        '<div class="fj_roll_summary">' +
        _("Chops: ${chops}, Breaks: ${breaks}, Misses: ${misses}")
          .replace("${chops}", args.chops || 0)
          .replace("${breaks}", args.breaks || 0)
          .replace("${misses}", args.misses || 0) +
        "</div>";
    }

    if (args.axe_broke) {
      html += '<div class="fj_roll_warning">' + _("The axe breaks!") + "</div>";
    }
    if (args.chainsaw_broke) {
      html += '<div class="fj_roll_warning">' + _("The chainsaw breaks!") + "</div>";
    }
    if (args.long_saw_failed) {
      html +=
        '<div class="fj_roll_warning">' +
        _("Long Saw breaks! It passes to the player on the right.") +
        "</div>";
    }

    html += "</div>";

    // Its own slot, so the decks and the pending card don't move
    var rollSlot = $("fj_roll_slot");
    if (!rollSlot) return;
    rollSlot.insertAdjacentHTML("beforeend", html);

    var diceResults = args.dice_results || [];
    if (diceResults.length > 0) {
      var diceData = diceResults.map((face, i) => ({ id: i + 1, face: face }));
      this.chopDiceStock = new BgaDice.LineStock(
        this.chopDiceManager,
        document.getElementById("fj_chop_dice_stock"),
      );
      await this.chopDiceStock.addDice(diceData);
      await this.chopDiceStock.rollDice(diceData);
    }
  }

  /**
   * Separate helper dice (Apprentice: 1 die, Babe: 2 dice), each on its own
   * line under the chopping roll. firstId keeps die ids unique per helper.
   */
  async showHelperRoll(faces, labelText, firstId) {
    var area = $("fj_apprentice_dice_stock");
    if (!area) return;

    var row = document.createElement("div");
    row.className = "fj_apprentice_row";
    var diceEl = document.createElement("div");
    row.appendChild(diceEl);
    area.appendChild(row);

    var diceData = faces.map((face, i) => ({ id: firstId + i, face: face }));
    var stock = new BgaDice.LineStock(this.apprenticeDiceManager, diceEl);
    await stock.addDice(diceData);
    await stock.rollDice(diceData);

    var label = document.createElement("span");
    label.className = "fj_apprentice_label";
    label.textContent = labelText;
    row.appendChild(label);
  }

  /**
   * A contest round (Side of Bacon): both players' dice side by side, in the
   * roll slot. Ties add another round under the first.
   */
  async showContestRoll(args) {
    var area = $("fj_chop_roll_area");
    if (args.round == 1 || !area || !area.classList.contains("fj_contest")) {
      if (area) area.remove();
      this.chopDiceStock = null;
      this.apprenticeDiceStock = null;
      var def = this.gamedatas.jackCards[args.card_type_arg];
      var rollSlot = $("fj_roll_slot");
      if (!rollSlot) return;
      rollSlot.insertAdjacentHTML(
        "beforeend",
        '<div id="fj_chop_roll_area" class="fj_chop_roll_results fj_contest">' +
          "<h3>" + (def ? _(def.name) : "") + "</h3>" +
          '<div id="fj_contest_rounds"></div></div>',
      );
    }

    var row = document.createElement("div");
    row.className = "fj_contest_row";
    $("fj_contest_rounds").appendChild(row);

    var sides = [
      [args.player_id, args.player_die],
      [args.target_id, args.target_die],
    ];
    var rolls = [];
    for (var i = 0; i < sides.length; i++) {
      var player = this.gamedatas.players[sides[i][0]];
      var cell = document.createElement("div");
      cell.className = "fj_contest_side";
      var name = document.createElement("span");
      name.className = "fj_contest_name";
      if (player) {
        name.textContent = player.name;
        name.style.color = "#" + player.color;
      }
      var diceEl = document.createElement("div");
      cell.appendChild(name);
      cell.appendChild(diceEl);
      row.appendChild(cell);

      // Unique die ids across the rounds of one contest
      var die = [{ id: 1000 + args.round * 2 + i, face: Number(sides[i][1]) }];
      var stock = new BgaDice.LineStock(this.contestDiceManager, diceEl);
      rolls.push(stock.addDice(die).then(() => stock.rollDice(die)));
    }
    await Promise.all(rolls);

    if (Number(args.player_die) === Number(args.target_die)) {
      var tie = document.createElement("span");
      tie.className = "fj_contest_tie";
      tie.textContent = _("Tie! Roll again");
      row.appendChild(tie);
    }
  }

  async showApprenticeRoll(args) {
    await this.showHelperRoll(
      [args.die_result],
      _("Apprentice") + ": " + (args.is_chop ? _("Chop!") : _("No chop")),
      100,
    );
  }

  onLeavingState(stateName) {
    switch (stateName) {
      case "selectTarget":
        this.onLeavingSelectTarget();
        break;

      case "selectTreesToSwitch":
        this.onLeavingSelectTreesToSwitch();
        break;

      case "playerTurn":
      case "reactionWindow":
        if (this.playerHand) {
          this.playerHand.setSelectionMode("none");
        }
        break;

      case "chooseCardToTake":
        document
          .querySelectorAll(".fj_choosable")
          .forEach((el) => el.classList.remove("fj_choosable"));
        break;
    }
  }

  onLeavingSelectTarget() {
    for (var player_id in this.gamedatas.players) {
      var playerArea = $("fj_player_" + player_id + "_area");
      if (playerArea) {
        playerArea.classList.remove("fj_selectable");
      }
    }
  }

  onLeavingSelectTreesToSwitch() {
    document
      .querySelectorAll(".fj-tree-card.fj_selectable")
      .forEach(function (el) {
        el.classList.remove("fj_selectable");
        el.classList.remove("fj_selected");
        delete el.dataset.switchSide;
      });
    this.switchTagsSelection = null;
    this._switchTagsMyIds = null;
    this._switchTagsTargetIds = null;
  }

  onUpdateActionButtons(stateName, args) {
    if (this.bga.players.isCurrentPlayerActive()) {
      switch (stateName) {
        case "playerTurn":
          break;

        case "selectTarget":
          // U2: one button per target, plus a way back
          (args.valid_targets || []).forEach((pid) => {
            this.bga.statusBar.addActionButton(
              this.bga.players.getFormattedPlayerName(pid),
              () =>
                this.bga.actions.performAction("actSelectTarget", {
                  target_id: pid,
                }),
              { id: "button_target_" + pid, color: "secondary" },
            );
          });
          this.bga.statusBar.addActionButton(
            _("Cancel"),
            () => this.bga.actions.performAction("actCancelCard"),
            { id: "button_cancel_card", color: "alert" },
          );
          break;

        case "chooseCardToTake":
          (args.cards || []).forEach((c) => {
            this.bga.statusBar.addActionButton(
              _(c.name),
              () =>
                this.bga.actions.performAction("actChooseCardToTake", {
                  card_id: c.card_id,
                }),
              { id: "button_take_" + c.card_id },
            );
          });
          break;

        case "selectTreesToSwitch":
          this.bga.statusBar.addActionButton(
            _("Confirm Switch"),
            () => {
              this.onConfirmSwitchTags();
            },
            { id: "button_confirm_switch" },
          );
          $("button_confirm_switch").classList.add("disabled");
          break;

        case "reactionWindow":
          // Decision 2: with nothing to react with, Pass clicks itself after a
          // short countdown, so others can't tell who holds a reaction card.
          var canReact = ((args._private || {}).reactionCardIds || []).length > 0;
          this.bga.statusBar.addActionButton(
            _("Pass"),
            () => {
              this.onPassReaction();
            },
            {
              id: "button_pass_reaction",
              color: canReact ? "secondary" : "primary",
              autoclick: !canReact,
            },
          );
          break;

        case "chooseTakeTree":
          this.bga.statusBar.addActionButton(
            _("Take Tree"),
            () => {
              this.onTakeTree();
            },
            { id: "button_take_tree" },
          );
          this.bga.statusBar.addActionButton(
            _("No Thanks"),
            () => {
              this.onDeclineTree();
            },
            { id: "button_decline_tree", color: "red" },
          );
          break;

        case "choppingRoll":
          var diceText =
            _("Roll Dice") +
            " (" +
            args.total_dice +
            " " +
            (args.total_dice === 1 ? _("die") : _("dice"));
          if (args.has_apprentice) {
            diceText += " + " + _("Apprentice");
          }
          if (args.has_babe) {
            diceText += " + " + _("Babe");
          }
          diceText += ")";
          this.bga.statusBar.addActionButton(
            diceText,
            () => {
              this.onChopRoll();
            },
            { id: "button_chop_roll" },
          );
          break;
      }
    }
  }

  ///////////////////////////////////////////////////
  //// Utility methods

  onPlayerHandSelectionChanged() {
    var items = this.playerHand.getSelection();

    var btnPlay = $("button_play_card");
    if (btnPlay) btnPlay.remove();
    var btnDiscard = $("button_discard");
    if (btnDiscard) btnDiscard.remove();
    var btnReaction = $("button_play_reaction");
    if (btnReaction) btnReaction.remove();

    if (items.length > 0 && this.bga.actions.checkAction("actPlayCard", true)) {
      var card_id = items[0].id;

      // Printed rules: discard only when no card can be played
      if (this.canDiscard) {
        this.bga.statusBar.addActionButton(
          _("Discard"),
          () => {
            this.onDiscardCard(card_id);
          },
          { id: "button_discard", color: "red" },
        );
      } else {
        this.bga.statusBar.addActionButton(
          _("Play Card"),
          () => {
            this.onPlayCard(card_id);
          },
          { id: "button_play_card" },
        );
      }
    } else if (
      items.length > 0 &&
      this.bga.actions.checkAction("actPlayReaction", true) &&
      (this.reactionCardIds || []).indexOf(String(items[0].id)) !== -1
    ) {
      var card_id = items[0].id;

      this.bga.statusBar.addActionButton(
        _("Play Reaction"),
        () => {
          this.onPlayReaction(card_id);
        },
        { id: "button_play_reaction" },
      );
    }
  }

  ///////////////////////////////////////////////////
  //// Player's action

  onPlayCard(card_id) {
    if (!this.bga.actions.checkAction("actPlayCard")) {
      return;
    }

    this.playerHand.unselectAll();

    this.bga.actions.performAction("actPlayCard", {
      card_id: card_id,
    });
  }

  onDiscardCard(card_id) {
    if (!this.bga.actions.checkAction("actDiscardCard")) {
      return;
    }

    this.playerHand.unselectAll();

    this.bga.actions.performAction("actDiscardCard", {
      card_id: card_id,
    });
  }

  onPlayReaction(card_id) {
    if (!this.bga.actions.checkAction("actPlayReaction")) {
      return;
    }

    this.playerHand.unselectAll();

    this.bga.actions.performAction("actPlayReaction", {
      card_id: card_id,
    });
  }

  onPassReaction() {
    if (!this.bga.actions.checkAction("actPassReaction")) {
      return;
    }

    this.bga.actions.performAction("actPassReaction");
  }

  onTakeTree() {
    if (!this.bga.actions.checkAction("actChooseTakeTree")) {
      return;
    }

    this.bga.actions.performAction("actChooseTakeTree", { take_tree: true });
  }

  onDeclineTree() {
    if (!this.bga.actions.checkAction("actChooseTakeTree")) {
      return;
    }

    this.bga.actions.performAction("actChooseTakeTree", { take_tree: false });
  }



  onChopRoll() {
    if (!this.bga.actions.checkAction("actChopRoll")) {
      return;
    }

    this.bga.actions.performAction("actChopRoll");
  }

  ///////////////////////////////////////////////////
  //// Reaction to cometD notifications

  setupNotifications() {
    this.bga.notifications.setupPromiseNotifications({
      prefix: "notif_",
      handlers: [this],
    });
  }

  /**
   * U5: every played card waits face up in the pending slot until it is
   * placed, resolved (pendingCardSettled) or blocked (cardBlocked).
   */
  async notif_cardPlayed(args) {
    this.addHandCount(args.player_id, -1);
    var card = { id: args.card_id, card_type_arg: args.card_type_arg };
    var fromStock = this.sourceStockFor(args.card_id);
    await this.pendingStock.addCard(
      card,
      fromStock
        ? { fromStock: fromStock }
        : { fromElement: $("fj_player_" + args.player_id + "_area") },
    );
  }

  async notif_pendingCardSettled(args) {
    await this.discardPendingCard(args.card_id, args.card_type_arg);
  }

  /** U2: the card goes back to the hand it came from. */
  async notif_cardReturned(args) {
    this.addHandCount(args.player_id, 1);
    if (args.player_id == this.bga.players.getCurrentPlayerId()) {
      await this.playerHand.addCard(
        { id: args.card_id, card_type_arg: args.card_type_arg },
        { fromStock: this.pendingStock },
      );
    } else {
      await this.pendingStock.removeCard({ id: args.card_id });
    }
  }

  async notif_cardDiscarded(args) {
    this.addHandCount(args.player_id, -1);

    if (
      args.player_id == this.bga.players.getCurrentPlayerId() &&
      this.playerHand
    ) {
      var card = { id: args.card_id, card_type_arg: args.card_type_arg };
      await this.discardPile.addCard(card, {
        fromStock: this.playerHand,
      });
    }
  }

  async notif_cardDrawn(args) {
    if (this.playerHand) {
      var card = { id: args.card.id, card_type_arg: args.card.type_arg };
      await this.playerHand.addCard(card, { fromStock: this.jackDeck });
    }
  }



  notif_cardDrawnPublic(args) {
    // The drawer gets the card itself through cardDrawn
    this.addHandCount(args.player_id, 1);
  }

  /** Server's deck sizes and top discard card (sent at a few sync points). */
  async notif_deckCounts(args) {
    for (var pid in args.handCounts || {}) {
      this.setHandCount(pid, args.handCounts[pid]);
    }
    this.jackDeck.setCardNumber(args.jackDeckCount);
    this.treeDeck.setCardNumber(args.treeDeckCount);
    var top = args.topDiscard
      ? { id: args.topDiscard.id, card_type_arg: args.topDiscard.type_arg }
      : null;
    await this.discardPile.setCardNumber(args.discardCount, top);
  }

  async notif_deckReshuffled(args) {
    await this.notif_deckCounts(args);
  }

  notif_targetSelected(args) {
    var targetArea = $("fj_player_" + args.target_id + "_area");
    if (targetArea) {
      targetArea.classList.add("fj_targeted");
      setTimeout(function () {
        targetArea.classList.remove("fj_targeted");
      }, 2000);
    }
  }

  async notif_reactionPlayed(args) {
    this.addHandCount(args.player_id, -1);

    var card = { id: args.card_id, card_type_arg: args.card_type_arg };
    var fromStock = this.sourceStockFor(args.card_id);
    await this.discardPile.addCard(
      card,
      fromStock ? { fromStock: fromStock } : undefined,
    );
  }

  notif_reactionPassed(args) {
  }

  async notif_treeDrawn(args) {
    var tree = {
      card_id: args.card_id,
      card_type_arg: args.card_type_arg,
      chops_current: 0,
      chops_required: args.chops_required,
    };

    this.displayTree(args.player_id, tree, { fromStock: this.treeDeck });
  }

  notif_treeChopped(args) {
    this.updateChopProgress(args.player_id, args.chops_current);
  }

  async notif_treeCompleted(args) {
    this.chopTokenStocks[args.player_id].removeAll();

    var treeStock = this.treeStocks[args.player_id];
    var existingCards = treeStock.getCards();
    var fromCard = existingCards.length > 0 ? existingCards[0] : null;
    var card = { id: args.tree_id, card_type_arg: args.card_type_arg };
    if (fromCard) {
      // Remove the active tree card first (different ID than cut_tree),
      // then add to cut pile animating from the tree area element
      treeStock.removeAll();
      await this.cutPileStocks[args.player_id].addCard(card, {
        fromElement: $("fj_tree_area_" + args.player_id),
      });
    } else {
      await this.cutPileStocks[args.player_id].addCard(card);
    }
    this.updatePanelTree(args.player_id);

    if (this["scoreCounter_" + args.player_id]) {
      this["scoreCounter_" + args.player_id].toValue(args.new_score);
    }
  }

  notif_scoreUpdate(args) {
    if (this["scoreCounter_" + args.player_id]) {
      this["scoreCounter_" + args.player_id].toValue(args.score);
    }
  }

  async notif_equipmentPlaced(args) {
    var card = { id: args.card_id, card_type_arg: args.card_type_arg };
    var fromStock = this.sourceStockFor(args.card_id);
    await this.inPlayStocks[args.player_id].addCard(
      card,
      fromStock ? { fromStock: fromStock } : undefined,
    );
  }

  async notif_equipmentDiscarded(args) {
    var card = { id: args.card_id, card_type_arg: args.card_type_arg };
    var stock = this.inPlayStocks[args.player_id];
    await this.discardPile.addCard(card, { fromStock: stock });
  }

  async notif_modifierApplied(args) {
    var card = { id: args.card_id, card_type_arg: args.card_type_arg };
    var fromStock = this.sourceStockFor(args.card_id);
    await this.inPlayStocks[args.player_id].addCard(
      card,
      fromStock ? { fromStock: fromStock } : undefined,
    );
  }

  async notif_modifierPrevented(args) {
    var card = { id: args.card_id, card_type_arg: args.card_type_arg };
    var fromStock = this.sourceStockFor(args.card_id);
    await this.discardPile.addCard(
      card,
      fromStock ? { fromStock: fromStock } : undefined,
    );
  }

  async notif_helpPlaced(args) {
    if (args.replaced_card_id) {
      this.inPlayStocks[args.player_id].removeCard({
        id: args.replaced_card_id,
      });
    }
    var card = { id: args.card_id, card_type_arg: args.card_type_arg };
    var fromStock = this.sourceStockFor(args.card_id);
    await this.inPlayStocks[args.player_id].addCard(
      card,
      fromStock ? { fromStock: fromStock } : undefined,
    );
  }

  async notif_helpDiscarded(args) {
    var card = { id: args.card_id, card_type_arg: args.card_type_arg };
    var stock = this.inPlayStocks[args.player_id];
    await this.discardPile.addCard(card, { fromStock: stock });
  }

  async notif_helpStolen(args) {
    var fromStock = this.inPlayStocks[args.target_id];
    if (args.replaced_card_id) {
      this.inPlayStocks[args.player_id].removeCard({
        id: args.replaced_card_id,
      });
    }
    var card = { id: args.card_id, card_type_arg: args.card_type_arg };
    await this.inPlayStocks[args.player_id].addCard(card, { fromStock });
  }

  async notif_equipmentStolen(args) {
    var fromStock = this.inPlayStocks[args.target_id];
    if (args.replaced_card_id) {
      this.inPlayStocks[args.player_id].removeCard({
        id: args.replaced_card_id,
      });
    }
    var card = { id: args.card_id, card_type_arg: args.card_type_arg };
    await this.inPlayStocks[args.player_id].addCard(card, { fromStock });
  }

  notif_axeBreakFailed(args) {
  }

  notif_forestFire(args) {
    var players = args.affected_players || [];
    for (var i = 0; i < players.length; i++) {
      this.treeStocks[players[i]].removeAll();
      this.chopTokenStocks[players[i]].removeAll();
      this.updatePanelTree(players[i]);
    }
  }

  async notif_switchTags(args) {
    if (args.player_tree) {
      this.cutPileStocks[args.player_id].removeCard({
        id: args.player_tree.cut_tree_id,
      });
    }
    if (args.target_tree) {
      this.cutPileStocks[args.target_id].removeCard({
        id: args.target_tree.cut_tree_id,
      });
    }

    if (args.player_tree) {
      await this.cutPileStocks[args.target_id].addCard({
        id: args.player_tree.cut_tree_id,
        card_type_arg: args.player_tree.card_type_arg,
      });
    }

    if (args.target_tree) {
      await this.cutPileStocks[args.player_id].addCard({
        id: args.target_tree.cut_tree_id,
        card_type_arg: args.target_tree.card_type_arg,
      });
    }

    if (this["scoreCounter_" + args.player_id]) {
      this["scoreCounter_" + args.player_id].toValue(args.player_new_score);
    }
    if (this["scoreCounter_" + args.target_id]) {
      this["scoreCounter_" + args.target_id].toValue(args.target_new_score);
    }
  }

  notif_treeHugger(args) {
    this.setSkipTurnIndicator(args.player_id, true);
  }

  notif_sasquatchMating(args) {
    this.setSkipTurnIndicator(args.player_id, true);
  }

  async notif_treeTaken(args) {
    // Clear target's tree and tokens
    this.chopTokenStocks[args.player_id].removeAll();
    this.treeStocks[args.player_id].removeAll();
    this.updatePanelTree(args.player_id);

    if (args.tree) {
      var tree = {
        card_id: args.tree.card_id,
        card_type_arg: args.tree.card_type_arg,
        chops_current: args.tree.chop_count,
        chops_required: args.tree.chops_required,
      };
      this.displayTree(args.active_id, tree, {
        fromElement: $("fj_tree_area_" + args.player_id),
      });
    }
  }

  notif_treeTakeDeclined(args) {
  }

  notif_sasquatchSightingRoll(args) {
    if (args.loses_turn) {
      this.setSkipTurnIndicator(args.player_id, true);
    }
  }

  async notif_choppingRoll(args) {
    await this.showChoppingRoll(args);
    await this.updateChopProgress(args.player_id, args.new_chop_count);
  }

  notif_choppingSkipped(args) {
  }

  async notif_apprenticeRoll(args) {
    await this.showApprenticeRoll(args);
    if (args.is_chop) {
      await this.updateChopProgress(args.player_id, args.new_chop_count);
    }
  }

  /** Babe's two separate dice. */
  async notif_helperRoll(args) {
    var def = this.gamedatas.jackCards[args.card_type_arg];
    await this.showHelperRoll(
      args.dice_results || [],
      (def ? _(def.name) : "") +
        ": " +
        _("Chops: ${chops}").replace("${chops}", args.chops || 0),
      200,
    );
    if (args.chops > 0) {
      await this.updateChopProgress(args.player_id, args.new_chop_count);
    }
  }

  /** Babe Biscuit: Babe comes back from the discard pile. */
  async notif_helpFromDiscard(args) {
    var card = { id: args.card_id, card_type_arg: args.card_type_arg };
    await this.inPlayStocks[args.player_id].addCard(card, {
      fromElement: $("fj_discard_pile"),
    });
  }

  /** Beavers: one player's tree in play is discarded. */
  notif_treeDiscarded(args) {
    this.treeStocks[args.player_id].removeAll();
    this.chopTokenStocks[args.player_id].removeAll();
    this.updatePanelTree(args.player_id);
  }

  /** Sasquatch Rampage: a player's whole hand goes to the discard pile. */
  async notif_handDiscarded(args) {
    this.setHandCount(args.player_id, 0);
    if (args.player_id != this.bga.players.getCurrentPlayerId()) return;
    var cards = this.playerHand.getCards();
    for (var i = 0; i < cards.length; i++) {
      await this.discardPile.addCard(cards[i], { fromStock: this.playerHand });
    }
  }

  /** Private: the new hand drawn after a Sasquatch Rampage. */
  async notif_cardsDrawn(args) {
    if (!this.playerHand) return;
    for (var i = 0; i < (args.cards || []).length; i++) {
      var c = args.cards[i];
      await this.playerHand.addCard(
        { id: c.id, card_type_arg: c.type_arg },
        { fromStock: this.jackDeck },
      );
    }
  }

  notif_cardsDrawnPublic(args) {
    this.addHandCount(args.player_id, args.count);
  }

  notif_caughtStealing(args) {
  }

  /** Contests (Side of Bacon): one round of both players' dice. */
  async notif_contestRoll(args) {
    await this.showContestRoll(args);
  }

  notif_contestWon(args) {
    var rounds = $("fj_contest_rounds");
    var winner = this.gamedatas.players[args.player_id];
    if (!rounds || !winner) return;
    rounds.insertAdjacentHTML(
      "afterend",
      '<div class="fj_roll_summary">' +
        _("${player_name} wins!").replace(
          "${player_name}",
          '<span style="color:#' + winner.color + '">' + winner.name + "</span>",
        ) +
        "</div>",
    );
  }

  /** Give Me a Hand: one chop of the roll goes to another player's tree. */
  async notif_chopGiven(args) {
    await this.updateChopProgress(args.target_id, args.new_chop_count);
  }

  /** Log Rolling: the loser skips their next turn. */
  notif_loseNextTurn(args) {
    this.setSkipTurnIndicator(args.player_id, true);
  }

  /** Speed Climb: the card goes beside the winner's cut pile as points. */
  async notif_bonusPoints(args) {
    var card = { id: args.card_id, card_type_arg: args.card_type_arg };
    var fromStock = this.sourceStockFor(args.card_id);
    await this.bonusStocks[args.player_id].addCard(
      card,
      fromStock ? { fromStock: fromStock } : undefined,
    );
    if (this["scoreCounter_" + args.player_id]) {
      this["scoreCounter_" + args.player_id].toValue(args.new_score);
    }
  }

  async notif_modifierRemoved(args) {
    var card = { id: args.card_id, card_type_arg: args.card_type_arg };
    var stock = this.inPlayStocks[args.player_id];
    await this.discardPile.addCard(card, { fromStock: stock });
  }

  notif_playerSkipped(args) {
    this.setSkipTurnIndicator(args.player_id, false);
  }

  async notif_cardBlocked(args) {
    await this.discardPendingCard(args.card_id, args.card_type_arg);
  }

  async notif_pendingCardDiscarded(args) {
    await this.discardPendingCard(args.card_id, args.card_type_arg);
  }

  ///////////////////////////////////////////////////
  //// Log formatting (U11)

  /**
   * Called by the framework before a log or title is formatted. Colors the
   * extra player-name args (only player_name/player_name2 are colored by
   * default) and draws the dice in roll messages.
   */
  bgaFormatText(log, args) {
    try {
      if (log && args) {
        ["target_name", "active_name", "original_owner_name", "actplayer_name", "source_name"]
          .forEach((key) => {
            if (typeof args[key] !== "string" || args[key].indexOf("<") !== -1) return;
            var player = Object.values(this.gamedatas.players).find(
              (p) => p.name === args[key],
            );
            if (player) {
              args[key] =
                '<span class="playername" style="color:#' + player.color + '">' +
                player.name + "</span>";
            }
          });
        // Only args used by the message survive in the reloaded log, so work
        // from the "4 1 6" text rather than dice_results.
        if (/^[1-6]( [1-6])*$/.test(String(args.dice_faces || ""))) {
          args.dice_faces = String(args.dice_faces)
            .split(" ")
            .map((f) => '<span class="fj_log_die fj_log_chop_' + f + '"></span>')
            .join("");
        }
        if (/^[1-6]( [1-6])*$/.test(String(args.helper_faces || ""))) {
          args.helper_faces = String(args.helper_faces)
            .split(" ")
            .map((f) => '<span class="fj_log_die fj_log_apprentice_' + f + '"></span>')
            .join("");
        }
        // Contest dice: plain numbers
        ["player_die", "target_die"].forEach((key) => {
          if (log.indexOf("${" + key + "}") !== -1 && /^[1-6]$/.test(String(args[key]))) {
            args[key] = '<span class="fj_log_number_die">' + args[key] + "</span>";
          }
        });
        if (log.indexOf("${die_result}") !== -1 &&
            /^[1-6]$/.test(String(args.die_result))) {
          args.die_result =
            '<span class="fj_log_die fj_log_apprentice_' + args.die_result + '"></span>';
        }
      }
    } catch (e) {
      console.error(e);
    }
    return { log: log, args: args };
  }
}
