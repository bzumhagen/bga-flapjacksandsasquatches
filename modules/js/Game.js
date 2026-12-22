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

    console.log("flapjacksandsasquatches constructor");

    // Card dimensions (display size - actual sprites are 358.44 x 500)
    this.cardWidth = 120;
    this.cardHeight = 167;

    // Stock objects for different card areas
    this.playerHand = null;
    this.inPlayStocks = {};
    this.cutPileStocks = {};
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
  }

  setup(gamedatas) {
    console.log("Starting game setup");
    console.log(gamedatas);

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
        var pos = cardDef.sprite_position || 0;
        var col = pos % 9;
        var row = Math.floor(pos / 9);
        div.style.backgroundImage =
          "url(" + g_gamethemeurl + "img/red_cards.jpg)";
        div.style.backgroundPosition =
          (col * 100) / 8 + "% " + (row * 100) / 4 + "%";
        div.style.backgroundSize = "900% auto";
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
        var pos = treeDef.sprite_position || 0;
        var col = pos % 4;
        var row = Math.floor(pos / 4);
        div.style.backgroundImage =
          "url(" + g_gamethemeurl + "img/tree_cards.jpg)";
        div.style.backgroundPosition = (col * 100) / 3 + "% " + row * 100 + "%";
        div.style.backgroundSize = "400% auto";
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
    var directions = ["S", "W", "N", "E", "S2", "W2", "N2", "E2"];

    var buildPlayerAreaHtml = (player_id, player, dir, extraClass) => {
      return (
        '<div id="player_' +
        player_id +
        '_area" class="player_area whiteblock playertable_' +
        dir +
        (extraClass ? " " + extraClass : "") +
        '">' +
        '<div class="playertablename" style="color:#' +
        player.color +
        '">' +
        player.name +
        '<span id="skip_indicator_' +
        player_id +
        '" class="skip_turn_indicator"></span>' +
        "</div>" +
        '<div class="player_play_area">' +
        '<div class="card_area_wrap tree_area_wrap">' +
        '<div class="card_area_label">' +
        _("Active Tree") +
        "</div>" +
        '<div class="tree_area" id="tree_area_' +
        player_id +
        '">' +
        '<div class="tree_card_slot" id="tree_card_slot_' +
        player_id +
        '"></div>' +
        '<div class="chop_token_container" id="chop_tokens_' +
        player_id +
        '"></div>' +
        "</div>" +
        "</div>" +
        '<div class="card_area_wrap">' +
        '<div class="card_area_label">' +
        _("In Play") +
        "</div>" +
        '<div class="in_play_area" id="in_play_area_' +
        player_id +
        '"></div>' +
        "</div>" +
        '<div class="card_area_wrap cut_pile_wrap">' +
        '<div class="card_area_label">' +
        _("Cut Trees") +
        "</div>" +
        '<div class="cut_pile" id="cut_pile_' +
        player_id +
        '"></div>' +
        "</div>" +
        "</div>" +
        "</div>"
      );
    };

    for (var player_id in gamedatas.players) {
      var player = gamedatas.players[player_id];
      var dir = directions.shift();
      if (player_id == currentPlayerId) {
        myAreaHtml = buildPlayerAreaHtml(
          player_id,
          player,
          dir,
          "my_player_area",
        );
      } else {
        opponentAreasHtml += buildPlayerAreaHtml(player_id, player, dir, "");
      }
    }

    var html =
      '<div id="flapjacksandsasquatches_game_area">' +
      '<div id="center_area" class="whiteblock">' +
      '<div id="tree_deck" class="deck"></div>' +
      '<div id="jack_deck" class="deck"></div>' +
      '<div id="discard_pile" class="deck"></div>' +
      "</div>" +
      '<div id="my_area">' +
      myAreaHtml +
      '<div id="myhand_wrap" class="whiteblock">' +
      "<h3>" +
      _("My hand") +
      "</h3>" +
      '<div id="myhand"></div>' +
      "</div>" +
      "</div>" +
      '<div id="opponent_areas">' +
      opponentAreasHtml +
      "</div>" +
      "</div>";

    this.bga.gameArea.getElement().insertAdjacentHTML("beforeend", html);

    // Event delegation for switch tags tree selection
    $("flapjacksandsasquatches_game_area").addEventListener("click", (evt) => {
      var cardEl = evt.target.closest(".fj-tree-card.selectable");
      if (!cardEl || !cardEl.dataset.switchSide) return;
      var cutTreeId = cardEl.id.replace("fj-tree-card-", "");
      this.onSelectSwitchTree(cardEl.dataset.switchSide, cutTreeId);
    });

    // Event delegation for player area clicks (target selection)
    $("opponent_areas").addEventListener("click", (evt) => {
      var playerArea = evt.target.closest(".player_area.selectable");
      if (!playerArea) return;
      if (!this.bga.actions.checkAction("actSelectTarget", true)) return;
      evt.preventDefault();
      evt.stopPropagation();
      var target_id = playerArea.id.replace("player_", "").replace("_area", "");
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

      // Show skip turn indicator if applicable
      if (player.skipNextTurn == 1) {
        this.setSkipTurnIndicator(player_id, true);
      }

      // Create per-player card stocks
      this.inPlayStocks[player_id] = new BgaCards.LineStock(
        this.jackCardManager,
        $("in_play_area_" + player_id),
        {
          sort: (a, b) => {
            var defA = this.gamedatas.jackCards[a.card_type_arg];
            var defB = this.gamedatas.jackCards[b.card_type_arg];
            var typeWeights = { equipment: 1, help: 2, plus_minus: 3 };
            var tA = defA ? typeWeights[defA.type] || 0 : 0;
            var tB = defB ? typeWeights[defB.type] || 0 : 0;
            if (tA !== tB) return tA - tB;
            // Axe equipment always first
            var axeA = defA && defA.subtype === "axe" ? 0 : 1;
            var axeB = defB && defB.subtype === "axe" ? 0 : 1;
            if (axeA !== axeB) return axeA - axeB;
            // Within same group, sort by card id (play order)
            return Number(a.id) - Number(b.id);
          },
        },
      );
      this.cutPileStocks[player_id] = new BgaCards.LineStock(
        this.treeCardManager,
        $("cut_pile_" + player_id),
      );

      // Active tree stock (one card at a time)
      this.treeStocks[player_id] = new BgaCards.LineStock(
        this.treeCardManager,
        $("tree_card_slot_" + player_id),
      );

      // Chop token stock overlaid on tree card via grid
      this.chopTokenStocks[player_id] = new BgaCards.LineStock(
        this.chopTokenManager,
        $("chop_tokens_" + player_id),
      );
    }

    // Setup player hand
    this.playerHand = new BgaCards.HandStock(
      this.jackCardManager,
      $("myhand"),
      {
        sort: (a, b) => {
          var typeWeights = {
            equipment: 100,
            plus_minus: 200,
            help: 300,
            action: 400,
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
    this.jackDeck = new BgaCards.Deck(this.jackCardManager, $("jack_deck"), {
      cardNumber: gamedatas.jackDeckCount || 0,
    });
    this.treeDeck = new BgaCards.Deck(this.treeCardManager, $("tree_deck"), {
      cardNumber: gamedatas.treeDeckCount || 0,
    });
    this.discardPile = new BgaCards.Deck(
      this.jackCardManager,
      $("discard_pile"),
      { cardNumber: gamedatas.discardCount || 0 },
    );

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

    console.log("Ending game setup");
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
    await Promise.all(additions);
  }

  setSkipTurnIndicator(player_id, active) {
    var indicator = $("skip_indicator_" + player_id);

    if (!indicator) return;
    if (active) {
      indicator.innerHTML = _("Skips Next Turn");
      indicator.classList.add("active");
    } else {
      indicator.classList.remove("active");
    }
  }

  ///////////////////////////////////////////////////
  //// Game & client states

  onEnteringState(stateName, args) {
    console.log("Entering state: " + stateName);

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
    }
  }

  onEnteringPlayerTurn(args) {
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
      var playerArea = $("player_" + pid + "_area");
      if (playerArea) {
        playerArea.classList.add("selectable");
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
        el.classList.add("selectable");
        el.dataset.switchSide = "my";
        this._switchTagsMyIds[tree.cut_tree_id] = true;
      }
    }

    var targetTrees = args.target_trees || [];
    for (var i = 0; i < targetTrees.length; i++) {
      var tree = targetTrees[i];
      var el = document.getElementById("fj-tree-card-" + tree.cut_tree_id);
      if (el) {
        el.classList.add("selectable");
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
      if (prevEl) prevEl.classList.remove("selected");
    }

    if (side === "my") {
      this.switchTagsSelection.myTreeId = cutTreeId;
    } else {
      this.switchTagsSelection.targetTreeId = cutTreeId;
    }

    var el = document.getElementById("fj-tree-card-" + cutTreeId);
    if (el) el.classList.add("selected");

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

    if (this.playerHand) {
      this.playerHand.setSelectionMode("single");
    }
  }

  /**
   * Show a chopping roll to every player. The area stays until the next roll
   * replaces it, so players can still read the last result.
   */
  async showChoppingRoll(args) {
    var existing = $("chop_roll_area");
    if (existing) existing.remove();
    this.chopDiceStock = null;
    this.apprenticeDiceStock = null;

    var html = '<div id="chop_roll_area" class="chop_roll_results">';
    var roller = this.gamedatas.players[args.player_id];
    var rollerName = roller
      ? '<span style="color:#' + roller.color + '">' + roller.name + "</span>"
      : "";
    html +=
      "<h3>" +
      _("${player_name}'s chopping roll").replace("${player_name}", rollerName) +
      "</h3>";
    html += '<div id="chop_dice_stock" class="dice_row"></div>';
    html += '<div id="apprentice_dice_stock" class="apprentice_row"></div>';
    if (args.total_dice > 0) {
      html +=
        '<div class="roll_summary">' +
        (args.chops || 0) +
        " " +
        _("Chop(s)") +
        ", " +
        (args.breaks || 0) +
        " " +
        _("Break(s)") +
        ", " +
        (args.misses || 0) +
        " " +
        _("Miss(es)") +
        "</div>";
    }

    if (args.axe_broke) {
      html += '<div class="roll_warning">' + _("The axe breaks!") + "</div>";
    }
    if (args.long_saw_failed) {
      html +=
        '<div class="roll_warning">' +
        _("Long Saw breaks! It passes to the player on the right.") +
        "</div>";
    }

    html += "</div>";

    // Insert inside center area (to the right of the decks)
    var centerArea = $("center_area");
    if (!centerArea) return;
    centerArea.insertAdjacentHTML("beforeend", html);

    var diceResults = args.dice_results || [];
    if (diceResults.length > 0) {
      var diceData = diceResults.map((face, i) => ({ id: i + 1, face: face }));
      this.chopDiceStock = new BgaDice.LineStock(
        this.chopDiceManager,
        document.getElementById("chop_dice_stock"),
      );
      await this.chopDiceStock.addDice(diceData);
      await this.chopDiceStock.rollDice(diceData);
    }
  }

  async showApprenticeRoll(args) {
    var row = $("apprentice_dice_stock");
    if (!row) return;

    var apprenticeData = [{ id: 100, face: args.die_result }];
    this.apprenticeDiceStock = new BgaDice.LineStock(
      this.apprenticeDiceManager,
      row,
    );
    await this.apprenticeDiceStock.addDice(apprenticeData);
    await this.apprenticeDiceStock.rollDice(apprenticeData);

    var label = document.createElement("span");
    label.className = "apprentice_label";
    label.textContent =
      _("Apprentice") + ": " + (args.is_chop ? _("Chop!") : _("No chop"));
    row.appendChild(label);
  }

  onLeavingState(stateName) {
    console.log("Leaving state: " + stateName);

    switch (stateName) {
      case "selectTarget":
        this.onLeavingSelectTarget();
        break;

      case "selectTreesToSwitch":
        this.onLeavingSelectTreesToSwitch();
        break;

      case "playerTurn":
        if (this.playerHand) {
          this.playerHand.setSelectionMode("none");
        }
        break;
    }
  }

  onLeavingSelectTarget() {
    for (var player_id in this.gamedatas.players) {
      var playerArea = $("player_" + player_id + "_area");
      if (playerArea) {
        playerArea.classList.remove("selectable");
      }
    }
  }

  onLeavingSelectTreesToSwitch() {
    document
      .querySelectorAll(".fj-tree-card.selectable")
      .forEach(function (el) {
        el.classList.remove("selectable");
        el.classList.remove("selected");
        delete el.dataset.switchSide;
      });
    this.switchTagsSelection = null;
    this._switchTagsMyIds = null;
    this._switchTagsTargetIds = null;
  }

  onUpdateActionButtons(stateName, args) {
    console.log("onUpdateActionButtons: " + stateName);

    if (this.bga.players.isCurrentPlayerActive()) {
      switch (stateName) {
        case "playerTurn":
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
          this.bga.statusBar.addActionButton(
            _("Pass"),
            () => {
              this.onPassReaction();
            },
            { id: "button_pass_reaction" },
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

        case "sasquatchSighting":
          this.bga.statusBar.addActionButton(
            _("Roll to avoid Sasquatch"),
            () => {
              this.onRollSave();
            },
            { id: "button_roll_save" },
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
      this.bga.actions.checkAction("actPlayReaction", true)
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
    console.log("onPlayCard: " + card_id);

    if (!this.bga.actions.checkAction("actPlayCard")) {
      return;
    }

    this.playerHand.unselectAll();

    this.bga.actions.performAction("actPlayCard", {
      card_id: card_id,
    });
  }

  onDiscardCard(card_id) {
    console.log("onDiscardCard: " + card_id);

    if (!this.bga.actions.checkAction("actDiscardCard")) {
      return;
    }

    this.playerHand.unselectAll();

    this.bga.actions.performAction("actDiscardCard", {
      card_id: card_id,
    });
  }

  onPlayReaction(card_id) {
    console.log("onPlayReaction: " + card_id);

    if (!this.bga.actions.checkAction("actPlayReaction")) {
      return;
    }

    this.playerHand.unselectAll();

    this.bga.actions.performAction("actPlayReaction", {
      card_id: card_id,
    });
  }

  onPassReaction() {
    console.log("onPassReaction");

    if (!this.bga.actions.checkAction("actPassReaction")) {
      return;
    }

    this.bga.actions.performAction("actPassReaction");
  }

  onTakeTree() {
    console.log("onTakeTree");

    if (!this.bga.actions.checkAction("actChooseTakeTree")) {
      return;
    }

    this.bga.actions.performAction("actChooseTakeTree", { take_tree: true });
  }

  onDeclineTree() {
    console.log("onDeclineTree");

    if (!this.bga.actions.checkAction("actChooseTakeTree")) {
      return;
    }

    this.bga.actions.performAction("actChooseTakeTree", { take_tree: false });
  }

  onRollSave() {
    console.log("onRollSave");

    if (!this.bga.actions.checkAction("actRollSave")) {
      return;
    }

    this.bga.actions.performAction("actRollSave");
  }

  onChopRoll() {
    console.log("onChopRoll");

    if (!this.bga.actions.checkAction("actChopRoll")) {
      return;
    }

    this.bga.actions.performAction("actChopRoll");
  }

  ///////////////////////////////////////////////////
  //// Reaction to cometD notifications

  setupNotifications() {
    console.log("notifications subscriptions setup");

    this.bga.notifications.setupPromiseNotifications({
      prefix: "notif_",
      handlers: [this],
    });
  }

  async notif_cardPlayed(args) {
    console.log("notif_cardPlayed", args);

    // Equipment, help, and plus_minus cards are moved from hand by their
    // placement handler (equipmentPlaced, helpPlaced, modifierApplied)
    // using fromStock for a smooth animation. Action and sasquatch cards
    // don't place anywhere, so animate them from hand to discard pile.
    var placementTypes = ["equipment", "help", "plus_minus"];
    if (
      placementTypes.indexOf(args.card_type) === -1 &&
      args.player_id == this.bga.players.getCurrentPlayerId() &&
      this.playerHand
    ) {
      var card = { id: args.card_id, card_type_arg: args.card_type_arg };
      await this.discardPile.addCard(card, {
        fromStock: this.playerHand,
      });
    }
  }

  async notif_cardDiscarded(args) {
    console.log("notif_cardDiscarded", args);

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
    console.log("notif_cardDrawn", args);

    if (this.playerHand) {
      var card = { id: args.card.id, card_type_arg: args.card.type_arg };
      await this.playerHand.addCard(card, { fromStock: this.jackDeck });
    }
  }



  notif_cardDrawnPublic(args) {
    // Log line only; the drawer gets the card through cardDrawn.
  }

  /** Server's deck sizes and top discard card (sent at a few sync points). */
  async notif_deckCounts(args) {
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
    console.log("notif_targetSelected", args);

    var targetArea = $("player_" + args.target_id + "_area");
    if (targetArea) {
      targetArea.classList.add("targeted");
      setTimeout(function () {
        targetArea.classList.remove("targeted");
      }, 2000);
    }
  }

  async notif_reactionPlayed(args) {
    console.log("notif_reactionPlayed", args);

    var card = { id: args.card_id, card_type_arg: args.card_type_arg };
    var inHand =
      this.playerHand &&
      this.playerHand.getCards().some((c) => c.id == args.card_id);
    await this.discardPile.addCard(
      card,
      inHand ? { fromStock: this.playerHand } : undefined,
    );
  }

  notif_reactionPassed(args) {
    console.log("notif_reactionPassed", args);
  }

  async notif_treeDrawn(args) {
    console.log("notif_treeDrawn", args);

    var tree = {
      card_id: args.card_id,
      card_type_arg: args.card_type_arg,
      chops_current: 0,
      chops_required: args.chops_required,
    };

    this.displayTree(args.player_id, tree, { fromStock: this.treeDeck });
  }

  notif_treeChopped(args) {
    console.log("notif_treeChopped", args);

    this.updateChopProgress(args.player_id, args.chops_current);
  }

  async notif_treeCompleted(args) {
    console.log("notif_treeCompleted", args);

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
        fromElement: $("tree_area_" + args.player_id),
      });
    } else {
      await this.cutPileStocks[args.player_id].addCard(card);
    }

    if (this["scoreCounter_" + args.player_id]) {
      this["scoreCounter_" + args.player_id].toValue(args.new_score);
    }
  }

  notif_scoreUpdate(args) {
    console.log("notif_scoreUpdate", args);

    if (this["scoreCounter_" + args.player_id]) {
      this["scoreCounter_" + args.player_id].toValue(args.score);
    }
  }

  async notif_equipmentPlaced(args) {
    console.log("notif_equipmentPlaced", args);
    var card = { id: args.card_id, card_type_arg: args.card_type_arg };
    var inHand =
      this.playerHand &&
      this.playerHand.getCards().some((c) => c.id == args.card_id);
    await this.inPlayStocks[args.player_id].addCard(
      card,
      inHand ? { fromStock: this.playerHand } : undefined,
    );
  }

  async notif_equipmentDiscarded(args) {
    console.log("notif_equipmentDiscarded", args);
    var card = { id: args.card_id, card_type_arg: args.card_type_arg };
    var stock = this.inPlayStocks[args.player_id];
    await this.discardPile.addCard(card, { fromStock: stock });
  }

  async notif_modifierApplied(args) {
    console.log("notif_modifierApplied", args);
    var card = { id: args.card_id, card_type_arg: args.card_type_arg };
    var inHand =
      this.playerHand &&
      this.playerHand.getCards().some((c) => c.id == args.card_id);
    await this.inPlayStocks[args.player_id].addCard(
      card,
      inHand ? { fromStock: this.playerHand } : undefined,
    );
  }

  async notif_modifierPrevented(args) {
    console.log("notif_modifierPrevented", args);
    var card = { id: args.card_id, card_type_arg: args.card_type_arg };
    var inHand =
      this.playerHand &&
      this.playerHand.getCards().some((c) => c.id == args.card_id);
    await this.discardPile.addCard(
      card,
      inHand ? { fromStock: this.playerHand } : undefined,
    );
  }

  async notif_helpPlaced(args) {
    console.log("notif_helpPlaced", args);
    if (args.replaced_card_id) {
      this.inPlayStocks[args.player_id].removeCard({
        id: args.replaced_card_id,
      });
    }
    var card = { id: args.card_id, card_type_arg: args.card_type_arg };
    var inHand =
      this.playerHand &&
      this.playerHand.getCards().some((c) => c.id == args.card_id);
    await this.inPlayStocks[args.player_id].addCard(
      card,
      inHand ? { fromStock: this.playerHand } : undefined,
    );
  }

  async notif_helpDiscarded(args) {
    console.log("notif_helpDiscarded", args);
    var card = { id: args.card_id, card_type_arg: args.card_type_arg };
    var stock = this.inPlayStocks[args.player_id];
    await this.discardPile.addCard(card, { fromStock: stock });
  }

  async notif_helpStolen(args) {
    console.log("notif_helpStolen", args);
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
    console.log("notif_equipmentStolen", args);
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
    console.log("notif_axeBreakFailed", args);
  }

  notif_forestFire(args) {
    console.log("notif_forestFire", args);
    var players = args.affected_players || [];
    for (var i = 0; i < players.length; i++) {
      this.treeStocks[players[i]].removeAll();
      this.chopTokenStocks[players[i]].removeAll();
    }
  }

  async notif_switchTags(args) {
    console.log("notif_switchTags", args);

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
    console.log("notif_treeHugger", args);
    this.setSkipTurnIndicator(args.player_id, true);
  }

  notif_sasquatchMating(args) {
    console.log("notif_sasquatchMating", args);
    this.setSkipTurnIndicator(args.player_id, true);
  }

  async notif_treeTaken(args) {
    console.log("notif_treeTaken", args);

    // Clear target's tree and tokens
    this.chopTokenStocks[args.player_id].removeAll();
    this.treeStocks[args.player_id].removeAll();

    if (args.tree) {
      var tree = {
        card_id: args.tree.card_id,
        card_type_arg: args.tree.card_type_arg,
        chops_current: args.tree.chop_count,
        chops_required: args.tree.chops_required,
      };
      this.displayTree(args.active_id, tree, {
        fromElement: $("tree_area_" + args.player_id),
      });
    }
  }

  notif_treeTakeDeclined(args) {
    console.log("notif_treeTakeDeclined", args);
  }

  notif_sasquatchSightingRoll(args) {
    console.log("notif_sasquatchSightingRoll", args);
    if (args.loses_turn) {
      this.setSkipTurnIndicator(args.player_id, true);
    }
  }

  async notif_choppingRoll(args) {
    console.log("notif_choppingRoll", args);
    await this.showChoppingRoll(args);
    await this.updateChopProgress(args.player_id, args.new_chop_count);
  }

  notif_choppingSkipped(args) {
    console.log("notif_choppingSkipped", args);
  }

  async notif_apprenticeRoll(args) {
    console.log("notif_apprenticeRoll", args);
    await this.showApprenticeRoll(args);
    if (args.is_chop) {
      await this.updateChopProgress(args.player_id, args.new_chop_count);
    }
  }

  async notif_modifierRemoved(args) {
    console.log("notif_modifierRemoved", args);
    var card = { id: args.card_id, card_type_arg: args.card_type_arg };
    var stock = this.inPlayStocks[args.player_id];
    await this.discardPile.addCard(card, { fromStock: stock });
  }

  notif_playerSkipped(args) {
    console.log("notif_playerSkipped", args);
    this.setSkipTurnIndicator(args.player_id, false);
  }

  notif_cardBlocked(args) {
    console.log("notif_cardBlocked", args);
  }

  notif_pendingCardDiscarded(args) {
    console.log("notif_pendingCardDiscarded", args);
  }
}
