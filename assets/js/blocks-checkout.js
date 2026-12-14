/**
 * Blocks checkout: a skin over the classic checkout's own controller, never a
 * second implementation of it. `assets/js/twoinc.js` already loads on
 * every front-end page, so `TwoCompanySearch`, `twoincCompanyCapture`,
 * `twoincAddressRoles` and the shared popover are already on this page. This
 * file owns only what a Blocks checkout shapes differently:
 *
 *   1. the hidden classic-shaped address inputs the controller reads and
 *      writes, one set per address role, mirrored both ways against Blocks'
 *      own cart data store;
 *   2. the two mount points — WooCommerce's own company row, or the payment
 *      tile — which mount the buyer sees is `window.twoinc`'s call, not this
 *      file's;
 *   3. handing the capture to the Store API as payment data.
 *
 * Every mode, the search transport, sole trader, manual entry and the capture
 * state machine stay in the base plugin.
 */
(function (window) {
  "use strict";

  var wc = window.wc || {};
  var wp = window.wp || {};
  var registry = wc.wcBlocksRegistry;
  var settings = wc.wcSettings;
  var element = wp.element;
  var name = window.twoincBlocksName;

  if (!registry || !settings || !element || !name) {
    return;
  }

  var data = settings.getSetting(name + "_data", null);
  if (!data) {
    return;
  }

  var decode =
    (wp.htmlEntities && wp.htmlEntities.decodeEntities) ||
    function (value) {
      return value;
    };
  var title = decode(data.title || "");
  /** Latches for the one-shot buy-button preselect (TWO-25800). */
  var preselected = false;
  var preselectClicked = false;
  /** Watches a disabled payment radio for the moment it becomes usable. */
  var enableWatcher = null;
  /** The node `enableWatcher` is attached to, so a replacement can rebind. */
  var enableWatchedRadio = null;

  // ------------------------------------------------------- shadow address

  /**
   * Blocks' address keys. The classic controller addresses the same fields as
   * `#<role>_<key>`, so mirroring them is what lets it run here unchanged.
   */
  var ADDRESS_KEYS = [
    "first_name",
    "last_name",
    "company",
    "address_1",
    "address_2",
    "city",
    "state",
    "postcode",
    "country",
    "phone",
    "email"
  ];

  var SHADOW_ID = "twoinc-blocks-shadow";

  var CHECKOUT_BLOCK_CLASS = "wp-block-woocommerce-checkout";

  /** What an address key's own id can be carried by; anything else under it is decoration. */
  var CONTROL_TAGS = ["input", "select", "textarea"];

  /** Both roles: Blocks renders delivery first, so mirroring one strands the other's control. */
  function addressRoles() {
    return [
      { role: twoincAddressRoles.invoice(), store: "billingAddress", setter: "setBillingAddress" },
      {
        role: twoincAddressRoles.delivery(),
        store: "shippingAddress",
        setter: "setShippingAddress"
      }
    ];
  }

  /** Capture carriers the controller owns outright, with no Blocks counterpart. */
  function captureIds(role) {
    return role === twoincAddressRoles.invoice()
      ? ["company_id", "company_name"]
      : [role + "_company_id"];
  }

  /** True while the store's own values are being written into the shadow. */
  var applying = false;
  var pushScheduled = false;
  /** Per role, keys the controller wrote: the value replaced, the sends left, whether the store holds it. */
  var dirty = {};
  /** The cap on how often one write is dispatched, its first send included. */
  var SENDS = 3;
  var pushing = false;
  /** Billing's own phone before a pick's first mirror, and the phone last written over it. */
  var phoneHold = null;
  var saveScheduled = false;
  var restored = false;
  /** Seeded from the session, so a mount that changes nothing sends nothing (TWO-27353). */
  var announcedActive = data && typeof data.chosen === "boolean" ? data.chosen : null;
  /**
   * One per cart-extensions request out whose answer may overwrite the
   * addresses: what the buyer has entered, put back over that answer (TWO-27188).
   */
  var holds = [];
  /** The cart totals the holds last saw: only a server answer brings new ones. */
  var holdTotals = null;
  /** Per role, the address object the holds last saw: the store hands out a new one per change. */
  var holdSeen = {};

  function cartStore() {
    return wp.data && wp.data.select && wp.data.select("wc/store/cart");
  }

  function storedAddress(key) {
    var store = cartStore();
    var customer = store && store.getCustomerData && store.getCustomerData();
    return (customer && customer[key]) || null;
  }

  /**
   * One address value as the buyer typed it. The Store API sends address
   * fields HTML-escaped, so a company "A & B" comes back as "A &amp; B";
   * the fields the controller reads hold text, and every comparison with
   * them is made in text too (TWO-27368).
   */
  function storedText(address, key) {
    return decode(asText(address[key]));
  }

  /** jQuery assigns `.value` and fires nothing, so an accessor is the only hook. */
  function announceWrites(input, announce) {
    var native = Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype, "value");
    Object.defineProperty(input, "value", {
      configurable: true,
      get: function () {
        return native.get.call(this);
      },
      set: function (value) {
        native.set.call(this, value);
        if (!applying) announce();
      }
    });
  }

  /** One dispatch per burst: a capture writes the number and the name separately. */
  function schedulePush() {
    if (pushScheduled) return;
    pushScheduled = true;
    Promise.resolve().then(function () {
      pushScheduled = false;
      push();
    });
  }

  /**
   * Snapshot the capture the way the classic checkout does on its own 3s
   * timer — on the write instead, so nothing here runs on a clock.
   */
  function scheduleSave() {
    if (saveScheduled) return;
    saveScheduled = true;
    Promise.resolve().then(function () {
      saveScheduled = false;
      if (typeof twoincDomHelper !== "undefined") twoincDomHelper.saveCheckoutInputs();
    });
  }

  function shadow() {
    var host = document.getElementById(SHADOW_ID);
    if (host) return host;

    host = document.createElement("div");
    host.id = SHADOW_ID;
    host.hidden = true;
    // The container `saveCheckoutInputs()`/`loadStorageInputs()` look for;
    // without one they recognise, nothing persists the capture.
    host.className = "checkout woocommerce-checkout custom-checkout";
    var add = function (id, announce) {
      var input = document.createElement("input");
      input.type = "text";
      input.id = id;
      announceWrites(input, announce);
      host.appendChild(input);
    };
    addressRoles().forEach(function (entry) {
      ADDRESS_KEYS.forEach(function (key) {
        add(entry.role + "_" + key, function () {
          var address = storedAddress(entry.store);
          // Null until an address answers, since by the push this write is the store's own value.
          var was = address ? storedText(address, key) : null;
          (dirty[entry.role] = dirty[entry.role] || {})[key] = {
            was: was,
            sends: SENDS,
            taken: false
          };
          schedulePush();
        });
      });
      captureIds(entry.role).forEach(function (id) {
        add(id, scheduleSave);
      });
    });
    document.body.appendChild(host);
    return host;
  }

  /**
   * The order total, in the markup `twoincDomHelper.getPrice()` reads. The
   * order-intent check keys its verdict cache on it, and Blocks' own totals
   * carry none of the classic classes.
   */
  function totalNode() {
    var host = shadow();
    var node = host.querySelector(".order-total");
    if (!node) {
      node = document.createElement("span");
      node.className = "order-total";
      node.innerHTML = '<span class="woocommerce-Price-amount"><bdi></bdi></span>';
      host.appendChild(node);
    }
    return node.querySelector("bdi");
  }

  function pullTotals() {
    var store = cartStore();
    var totals = store && store.getCartTotals && store.getCartTotals();
    if (!totals) return;

    var decimals = totals.currency_minor_unit == null ? 2 : totals.currency_minor_unit;
    var unit = Math.pow(10, decimals);
    var separator = (window.twoinc && window.twoinc.price_decimal_separator) || ".";
    totalNode().textContent = ((totals.total_price || 0) / unit)
      .toFixed(decimals)
      .replace(".", separator);
  }

  /** The store's addresses into the fields the controller reads. */
  function pull() {
    shadow();

    var moved = false;
    addressRoles().forEach(function (entry) {
      var address = storedAddress(entry.store);
      if (!address) return;
      var written = dirty[entry.role] || {};

      applying = true;
      ADDRESS_KEYS.forEach(function (key) {
        var held = written[key];
        // Skipped only until the store holds this write; the record outlives that.
        if (held && !held.taken) return;
        var input = document.getElementById(entry.role + "_" + key);
        var value = storedText(address, key);
        // [DIAG TEMP TWO-27630]
        if (input && input.value !== value && (key === "company" || key === "country") && typeof twoincDiagTemp !== "undefined") {
          twoincDiagTemp.note("PULL " + entry.role + "." + key + " " + JSON.stringify(input.value) + "->" + JSON.stringify(value));
        }
        if (input && input.value !== value) {
          // [DIAG TEMP TWO-27630]
          if (typeof twoincDiagTemp !== "undefined") twoincDiagTemp.count("pull " + entry.role + "." + key);
          input.value = value;
          moved = true;
        }
      });
      applying = false;
    });

    return moved;
  }

  /** Blocks names a plain input for its key alone, a widget's for the key plus a suffix. */
  function keyFromId(suffix) {
    var found = null;
    ADDRESS_KEYS.forEach(function (key) {
      if (suffix === key || suffix.indexOf(key + "-") === 0) found = key;
    });
    return found;
  }

  /**
   * `role`'s own control for `key`, whichever id Blocks gave it — the bare key
   * or the key plus a widget suffix, which the two roles need not match on.
   * Form controls only: an error, hint or wrapper node under the same stem
   * would otherwise read as this role having a control the buyer can edit.
   */
  function counterpartControl(role, key) {
    var stem = role + "-" + key;
    var selector = CONTROL_TAGS.map(function (tag) {
      return tag + '[id="' + stem + '"], ' + tag + '[id^="' + stem + '-"]';
    }).join(", ");
    return document.querySelector(selector);
  }

  /** Which of `role`'s held keys the input `id` is the buyer's control for, if any. */
  function editedKey(role, id) {
    var found = null;
    addressRoles().forEach(function (entry) {
      if (found || id.indexOf(entry.role + "-") !== 0) return;
      var key = keyFromId(id.slice(entry.role.length + 1));
      if (!key) return;
      // Roles Blocks mirrors render one control between them, so that edit is this role's too.
      if (entry.role === role || !counterpartControl(role, key)) {
        found = key;
      }
    });
    return found;
  }

  /**
   * The control repainting its display field rather than the buyer editing it. In
   * address-area placement that field is the buyer's only company input, and the
   * control sets no flag — the repaint rewriting the held name is the one tell.
   */
  function isOwnRepaint(target, role, key) {
    // `window.twoinc` because `companyFieldSelector()` reads the placement off it.
    if (typeof twoincCompanySearchControls === "undefined" || !window.twoinc || !target.matches) {
      return false;
    }
    var own = twoincCompanySearchControls.some(function (search) {
      var selector = search.companyFieldSelector();
      return !!selector && target.matches(selector);
    });
    if (!own) return false;
    var input = document.getElementById(role + "_" + key);
    return !!input && target.value === input.value;
  }

  /**
   * Blocks renders the contact email once, under a bare id any other form on
   * the page — a newsletter signup, a login — could equally be using.
   */
  function isContactEmail(target) {
    if (target.id !== "email" || !target.closest) return false;
    return !!target.closest("." + CHECKOUT_BLOCK_CLASS);
  }

  /**
   * A buyer edit ends that field's write: a field cleared back to what the write
   * replaced is otherwise the stale cart response `push()` defends against.
   */
  function releaseOnEdit(event) {
    var target = event.target;
    var id = (target && target.id) || "";
    if (!id) return;
    addressRoles().forEach(function (entry) {
      var written = dirty[entry.role];
      if (!written) return;
      var key = isContactEmail(target) ? "email" : editedKey(entry.role, id);
      if (key && !isOwnRepaint(target, entry.role, key)) delete written[key];
    });
  }

  /**
   * What the controller wrote into those fields, back to the store — and only
   * that. Sending every divergent key would push the buyer's own concurrent
   * edit back to its previous value.
   *
   * Nothing acknowledges a dispatch, so a store reading as the value the write
   * replaced is the only sign a cart response older than the write landed.
   *
   * A key's record ends here on either of two answers from the store — a third
   * value, which is nobody's but the buyer's, or `was` again with no sends left
   * — and on its shadow input having gone, which no send can read a value from.
   * The store holding the written value ends the `pull()` skip alone, so the
   * record still opposes a revert after that. A role whose address has not
   * resolved yet is skipped with its records intact.
   */
  function push() {
    // A dispatch can notify subscribers synchronously: spend a send per store pass, not per notification.
    if (pushing) return;
    pushing = true;
    try {
      addressRoles().forEach(function (entry) {
        var written = dirty[entry.role] || {};
        var address = storedAddress(entry.store);
        // Held, not dropped: the cart resolves ticks after the microtask push a write queues.
        if (!address) return;

        var patch = null;
        Object.keys(written).forEach(function (key) {
          var held = written[key];
          var input = document.getElementById(entry.role + "_" + key);
          var stored = storedText(address, key);
          // No address at the write: the first to answer is what it replaced. Ahead
          // of the agreement below, which would leave `was` unset for the next value.
          if (held.was === null) held.was = stored;
          // The store holds it, so `pull()` owns the field again — `was` and the
          // sends left stay, or a revert to `was` after this goes unopposed.
          if (input && input.value === stored) {
            held.taken = true;
            return;
          }
          if (!input || stored !== held.was || !held.sends) {
            delete written[key];
            return;
          }
          held.sends -= 1;
          // Not held any more, so `pull()` must not paint over this re-send.
          held.taken = false;
          patch = patch || {};
          patch[key] = input.value;
        });

        if (!patch) return;
        var cart = wp.data.dispatch("wc/store/cart");
        // Blocks copies delivery into billing on its own form's change, on the tick and once on
        // mount, never on a store write: without this a re-pick leaves the last company's billing (TWO-27358).
        var mirror = entry.store === "shippingAddress" && shippingIsBilling();
        // Ahead of every dispatch, whose notifications run `settleBillingPhone()`.
        if (mirror) holdBillingPhone(patch);
        // [DIAG TEMP TWO-27630]
        if (typeof twoincDiagTemp !== "undefined") {
          twoincDiagTemp.count("push " + entry.role + ":" + Object.keys(patch).join(","));
        }
        cart[entry.setter](patch);
        if (mirror) mirrorToBilling(cart, patch);
      });
    } finally {
      pushing = false;
    }
  }

  /** "Use same address for billing" is ticked. The checkout store exists only where Blocks' checkout does. */
  function shippingIsBilling() {
    var checkout = wp.data && wp.data.select && wp.data.select("wc/store/checkout");
    return !!(checkout && checkout.getUseShippingAsBilling && checkout.getUseShippingAsBilling());
  }

  /**
   * Only a pick or a stale answer's revert sends a phone, so billing's phone now
   * is the hold's to correct, not someone else's. Its own phone is kept once per hold.
   */
  function holdBillingPhone(patch) {
    var billing = storedAddress("billingAddress");
    if (!("phone" in patch) || !billing) return;
    var current = asText(billing.phone);
    phoneHold = { before: phoneHold ? phoneHold.before : current, written: current };
  }

  /** Every key but the phone as written; the phone through `settleBillingPhone()`. */
  function mirrorToBilling(cart, patch) {
    var rest = Object.assign({}, patch);
    delete rest.phone;
    if (Object.keys(rest).length) cart.setBillingAddress(rest);
    settleBillingPhone();
  }

  /**
   * While a pick holds billing's phone: the delivery phone, or billing's own from
   * before the pick when that is empty. On older WooCommerce (7.6 among them) a
   * typed phone reaches the delivery address alone, and a pick with no registered
   * phone clears the last one. Billing holding anything but what was written here
   * is someone else's, and ends the hold.
   */
  function settleBillingPhone() {
    if (!phoneHold || !shippingIsBilling()) return;
    var shipping = storedAddress("shippingAddress");
    var billing = storedAddress("billingAddress");
    if (!shipping || !billing) return;
    if (asText(billing.phone) !== phoneHold.written) {
      phoneHold = null;
      return;
    }
    var phone = asText(shipping.phone) || phoneHold.before;
    if (phone === phoneHold.written) return;
    // Ahead of the dispatch, whose notification lands back here.
    phoneHold.written = phone;
    wp.data.dispatch("wc/store/cart").setBillingAddress({ phone: phone });
  }

  function asText(value) {
    return value == null ? "" : String(value);
  }

  // -------------------------------------------------------------- mounting

  function control() {
    return typeof twoincSelectWooHelper === "undefined" ? null : twoincSelectWooHelper;
  }

  /** The control is already anchored to the host it would mount on now. */
  function isMounted(search) {
    // Manual entry releases the field, which is not an unmount.
    if (twoincCompanyCapture.modeFor(search.role) === "manual") return true;
    if (search.panel) return search.panel.isBound();
    var field = document.querySelector(search.companyFieldSelector());
    return !!(field && field.closest("." + search.fieldWrapClass));
  }

  /** A Blocks address edit is what a classic `updated_checkout` is. */
  function resync() {
    var search = control();
    if (!search || !window.twoinc || typeof Twoinc === "undefined") return;
    if (typeof twoincDiagTemp !== "undefined") twoincDiagTemp.count("resync"); // [DIAG TEMP TWO-27630]
    Twoinc.getInstance().onUpdatedCheckout();
  }

  /**
   * Blocks' company row is the controller's DISPLAY row — the search
   * control's own visible surface — not the native one. The distinction is
   * load-bearing: `toggleBusinessFields()` hides the native row whenever the
   * search is the active surface, which on a Blocks checkout is the buyer's
   * only company field.
   */
  function anchorRow(search) {
    var field = document.querySelector(search.addressFieldSelector);
    var row = field && field.closest(".wc-block-components-text-input");
    if (!row) return;

    var id = search.addressFieldSelector.slice(1) + "_field";
    if (row.id !== id) row.id = id;
    nativeRow(search, row);
    noteSlot(search, row);
  }

  /**
   * And the native row itself, which carries no field here — only the link
   * back out of manual entry, which the controller hangs on this id.
   *
   * A CHILD of the company row, not its sibling: the controller re-inserts the
   * company-number summary directly after that row on every render, so a
   * sibling here competes for the same slot and the two swap places forever.
   */
  function nativeRow(search, row) {
    var id = search.nativeCompanyRowSelector().slice(1);
    var native = document.getElementById(id);
    if (!native) {
      native = document.createElement("div");
      native.id = id;
      native.className = "hidden";
    }
    if (native.parentElement !== row) row.appendChild(native);
  }

  /**
   * A per-role host for the sole-trader note, which is what the controller
   * asks for per-country availability behind. Neither classic host is on a
   * Blocks page: the invoice role's sits in the gateway description, rendered
   * only for the selected method, and the delivery role's comes from a
   * classic-only hook (TWO-25776).
   */
  function noteSlot(search, row) {
    var cls = "twoinc-sole-trader-note-slot-blocks-" + search.role;
    search.soleTraderNoteSlotClass = cls;
    if (row.querySelector("." + cls)) return;
    var slot = document.createElement("div");
    slot.className = "twoinc-sole-trader-note-slot-blocks " + cls + " hidden";
    row.appendChild(slot);
    // Any refresh that ran before this host existed answered "no sole trader" and cached nothing.
    search.soleTrader.refresh();
  }

  function mount() {
    if (!control() || !window.twoinc) return;

    twoincCompanySearchControls.forEach(function (search) {
      // Address-area placement mounts on core's own company row; the tile mount the controller builds.
      search.addressFieldSelector = "#" + search.role + "-company";
      anchorRow(search);
      if (!isMounted(search)) {
        if (!search.isTileLocation() && !document.querySelector(search.addressFieldSelector)) {
          return;
        }
        // `toggleBusinessFields()`'s own split: only the invoice role has a tile mount.
        if (search.role === twoincAddressRoles.primary()) {
          search.syncCompanySearchTileLocation();
        } else {
          search.rebindUnlessManual();
        }
      }
      // Outside the mount guard: a restored capture can land before its anchor row exists.
      search.renderCompanySummary();
    });
  }

  /**
   * Tell the cart this gateway is (or is no longer) the chosen method, so the
   * term surcharge reaches the order summary before submit.
   */
  function announceChoice(active) {
    var api = wc.blocksCheckout;
    if (!api || !api.extensionCartUpdate) return null;
    var args = { namespace: "twoinc-payment-gateway", data: { active: active } };
    if (!extensionOverwritesAddresses()) return api.extensionCartUpdate(args);
    // A company cleared on a country change blanks its address and asks for this in one
    // tick: the blanks reach the store first, or the snapshot holds the old address.
    push();
    var held = storedAddresses();
    var update = api.extensionCartUpdate(args);
    if (!held) return update;
    // Only once the call has returned: one that throws must not pause the sync for good.
    holds.push(held);
    seeStore();
    var release = function () {
      holds.splice(holds.indexOf(held), 1);
      putBack(held);
      onCartChange();
    };
    return Promise.resolve(update).then(
      function (response) {
        release();
        return response;
      },
      function (error) {
        release();
        throw error;
      }
    );
  }

  /**
   * Before WooCommerce 9.5 the cart-extensions answer replaces the store's
   * addresses outright, including one Blocks is still holding back because a
   * required field is blank. A country the buyer just changed then snaps back
   * to the one the server last saw (TWO-27188). From 9.5 Blocks leaves an
   * address it has not sent alone, so nothing here runs there, nor on a
   * version that is missing or does not read as one.
   */
  function extensionOverwritesAddresses() {
    var match = /^(\d+)(?:\.(\d+))?/.exec(String(settings.getSetting("wcVersion", "") || ""));
    if (!match) return false;
    var major = parseInt(match[1], 10);
    return major < 9 || (major === 9 && parseInt(match[2] || "0", 10) < 5);
  }

  function cartTotals() {
    var store = cartStore();
    return (store && store.getCartTotals && store.getCartTotals()) || null;
  }

  /**
   * An address change while a request is out is the buyer's, and is what goes
   * back over the answer rather than the address as it was when the request
   * went out (TWO-27188). Blocks writes an edit as a new address object and
   * leaves the totals alone, while a server answer replaces the whole cart,
   * totals included. Any other change (an error, a progress flag) leaves the
   * address object as it was, so it is not read as an edit either.
   */
  function keepEdits() {
    var seen = holdSeen;
    var answered = cartTotals() !== holdTotals;
    seeStore();
    if (answered) return;
    addressRoles().forEach(function (entry) {
      var address = holdSeen[entry.store];
      if (!address || address === seen[entry.store]) return;
      holds.forEach(function (held) {
        if (held[entry.store]) held[entry.store] = Object.assign({}, address);
      });
    });
  }

  /** What the holds compare the next store change against. */
  function seeStore() {
    holdTotals = cartTotals();
    holdSeen = {};
    addressRoles().forEach(function (entry) {
      holdSeen[entry.store] = storedAddress(entry.store);
    });
  }

  /** Each role's address as the store holds it now, or null before the cart resolves. */
  function storedAddresses() {
    var held = {};
    var any = false;
    addressRoles().forEach(function (entry) {
      var address = storedAddress(entry.store);
      if (!address) return;
      held[entry.store] = Object.assign({}, address);
      any = true;
    });
    return any ? held : null;
  }

  /**
   * The keys an answer changed, back to what the buyer last entered. A value
   * the answer only normalised (a postcode's case, say) goes back as typed
   * too, as the field showed it before the answer landed.
   */
  function putBack(held) {
    addressRoles().forEach(function (entry) {
      var was = held[entry.store];
      var now = storedAddress(entry.store);
      if (!was || !now) return;
      var patch = null;
      Object.keys(was).forEach(function (key) {
        if (now[key] === was[key]) return;
        patch = patch || {};
        patch[key] = was[key];
      });
      if (patch) wp.data.dispatch("wc/store/cart")[entry.setter](patch);
    });
  }

  /**
   * Every role's capture carriers, unresolved and under the ids the classic
   * checkout posts them as — `process_payment()` owns the invoice-first,
   * delivery-fallback precedence, and Blocks serialises no hidden input of its
   * own for it to read.
   */
  function captured() {
    var payload = twoincTermsConsent.payload();
    // The term the chips show, as the classic form posts it: the last field of
    // the name wins there, which is the chips' own once they render. Without
    // it the order is booked on the term held for the buyer (TWO-27633).
    var terms = document.querySelectorAll("input[name='two_selected_term']");
    if (terms.length > 0) payload.two_selected_term = terms[terms.length - 1].value;
    if (!control()) return payload;
    twoincCompanySearchControls.forEach(function (search) {
      var company = search.readCapturedCompany();
      // A carrier's selector minus its "#" is the POST key the server reads.
      payload[twoincCompanyCapture.numberFieldSelector(search.role).slice(1)] =
        company.organization_number || "";
      payload[twoincCompanyCapture.nameFieldSelector(search.role).slice(1)] =
        company.company_name || "";
    });
    payload[twoincCompanyCapture.MANUAL_ENTRY_KEY] = twoincCompanyCapture.manualEntryFlag();
    return payload;
  }

  // ----------------------------------------------------------- tile markup

  function html(markup, className) {
    if (!markup) {
      return null;
    }
    return element.createElement("span", {
      className: className,
      dangerouslySetInnerHTML: { __html: markup }
    });
  }

  function Label() {
    return element.createElement(
      "span",
      { className: "twoinc-blocks-label" },
      element.createElement("span", { className: "twoinc-blocks-title" }, title),
      data.iconUrl
        ? element.createElement("img", {
            src: data.iconUrl,
            alt: title,
            className: "twoinc-blocks-icon"
          })
        : null,
      html(data.about, "twoinc-blocks-about")
    );
  }

  function Content(props) {
    var events = props && props.eventRegistration;
    var responses = props && props.emitResponse;

    element.useEffect(
      function () {
        if (!events) return undefined;
        return events.onPaymentSetup(function () {
          // The classic checkout's TWO-25657 gate: a declined or failed
          // availability check leaves Two unplaceable (TWO-26292).
          if (twoincDomHelper.paymentMethodSelectable === false) {
            return { type: responses.responseTypes.ERROR, message: data.unavailable };
          }
          var refusal = twoincTermsConsent.validate();
          if (refusal) {
            return { type: responses.responseTypes.ERROR, message: refusal };
          }
          return {
            type: responses.responseTypes.SUCCESS,
            meta: { paymentMethodData: captured() }
          };
        });
      },
      [events, responses]
    );

    element.useEffect(function () {
      mount();
      resync();

      // The controller asks for a totals recalculation the classic way after a
      // term is picked, and re-renders its chips off the answer.
      var recalculate = function () {
        var updated = announceChoice(true);
        if (updated && updated.then) updated.then(resync);
      };
      window.jQuery(document.body).on("update_checkout.twoincBlocks", recalculate);

      return function () {
        window.jQuery(document.body).off("update_checkout.twoincBlocks", recalculate);
      };
    }, []);

    return element.createElement(
      "span",
      { className: "twoinc-blocks-content" },
      html(data.description, "twoinc-blocks-description"),
      html(data.terms, "twoinc-blocks-terms")
    );
  }

  /**
   * The controller's own restore pass, which `initialize(true)` runs on a
   * classic checkout and nothing runs here. The country tracker is seeded
   * after it, for the reason that call documents: seeded first, the next
   * re-render reads the restored country as a change and destroys what the
   * restore just put back.
   */
  function restore() {
    if (restored || !control() || !window.twoinc || typeof twoincDomHelper === "undefined") return;
    // Not before the cart has RESOLVED: until then the store answers with a
    // blank address, and the snapshot would be written into empty fields and
    // pushed back over the buyer's real address when it lands. Asked of
    // `getCartData`, which carries the resolver — `getCustomerData` has none,
    // so its resolution never finishes.
    var store = cartStore();
    if (!store || !store.hasFinishedResolution) return;
    // Asked for, not merely waited on: nothing else in this file selects it,
    // so the resolver only ever starts because of this call.
    if (store.getCartData) store.getCartData();
    if (!store.hasFinishedResolution("getCartData")) return;
    if (!storedAddress("billingAddress")) return;
    restored = true;
    shadow();
    // Before the snapshot, as `initialize()` does: it is what sets the flag
    // `loadStorageInputs()` reads to leave a signed-in buyer's own stored
    // company alone.
    twoincDomHelper.loadUserMetaInputs();
    twoincDomHelper.loadStorageInputs();
    twoincDomHelper.restoreCapturedCompany();
    twoincCompanySearchControls.forEach(function (search) {
      search.seedCountry();
    });
  }

  function onCartChange() {
    // A country change is what the controller re-reads its per-country
    // gates on, the same pass a classic `updated_checkout` triggers.
    pullTotals();
    // The addresses a cart-extensions answer just overwrote are not the buyer's: they are put
    // back before anything reads them (TWO-27188).
    if (holds.length) {
      keepEdits();
      return;
    }
    // Before `pull()`, so a key this pass releases is repainted from the store in it.
    push();
    settleBillingPhone();
    var moved = pull();
    restore();
    if (moved) resync();
    mount();
  }

  function bootstrap() {
    // The controller this file skins is a declared dependency; absent it, nothing to mount.
    if (!control()) return;
    if (typeof twoincDiagTemp !== "undefined") twoincDiagTemp.start(); // [DIAG TEMP TWO-27630]
    pull();
    pullTotals();
    // Before the restore: mounting is what points the control at this
    // checkout's own company field, and the restore paints into it.
    mount();
    restore();
    resync();
    observeCheckout();
    // On the document: Blocks re-creates its own inputs, and a select fires only `change`.
    ["input", "change"].forEach(function (type) {
      document.addEventListener(type, releaseOnEdit, true);
    });
    if (!wp.data || !wp.data.subscribe) return;
    wp.data.subscribe(onCartChange, "wc/store/cart");
    // Preselect BEFORE the first announcement, or the announcement is about a
    // method the buyer is about to be moved off (TWO-25800).
    wp.data.subscribe(preselectOnce, "wc/store/payment");
    preselectOnce();
    wp.data.subscribe(announceActiveMethod, "wc/store/payment");
    announceActiveMethod();
  }

  /**
   * Select this tile once, when the buyer arrived from the product-page buy
   * button (TWO-25800).
   *
   * Classic checkout gets this from core, which reads the same session key the
   * button wrote. Blocks has no server-side equivalent, so the selection is
   * made here by clicking the option's own radio: that goes through the same
   * path the buyer's own click takes, so every effect the block expects
   * happens, unlike writing to the store directly.
   *
   * Once only, and never against the buyer: `preselect` is false as soon as
   * the session stops naming this gateway, which happens the moment they pick
   * another one.
   */
  /**
   * Retry the preselect when a disabled radio becomes enabled.
   *
   * Returns whether the wait is now being watched for. One observer at a time,
   * disconnected as soon as it fires, because `preselectOnce` re-runs from
   * here and may spend the attempt.
   */
  function watchForEnable(radio) {
    if (typeof window.MutationObserver !== "function") return false;
    // Already watching this exact node.
    if (enableWatcher && enableWatchedRadio === radio) return true;
    // Blocks can replace the radio while checkout resolves. An observer left
    // on the old, now-disconnected node never fires again, so the preselect
    // would hang outstanding with announcements suppressed behind it. Rebind
    // onto whichever node is live.
    stopWatchingForEnable();
    enableWatcher = new window.MutationObserver(function () {
      if (radio.disabled) return;
      stopWatchingForEnable();
      preselectOnce();
    });
    enableWatchedRadio = radio;
    enableWatcher.observe(radio, { attributes: true, attributeFilter: ["disabled"] });
    return true;
  }

  /**
   * The one way to reach a terminal state, so no path can land or abandon
   * while leaving an observer attached to a node nobody looks at again.
   */
  function finishPreselect() {
    preselected = true;
    stopWatchingForEnable();
    // Reaching a terminal state is exactly when the suppression lifts, so
    // reconcile now rather than waiting for a store change that a withdrawn
    // gateway may never produce. Idempotent: announceActiveMethod() drops an
    // unchanged choice.
    announceActiveMethod();
  }

  function stopWatchingForEnable() {
    if (!enableWatcher) return;
    enableWatcher.disconnect();
    enableWatcher = null;
    enableWatchedRadio = null;
  }

  /**
   * INVARIANT: every exit from this function leaves the preselect in exactly
   * one of three states, and never any other.
   *
   *   LANDED     `preselected` true, the store names this method.
   *   ABANDONED  `preselected` true on purpose, which releases
   *              announceActiveMethod() so the session can be corrected.
   *   WAITING    something live will call this again: the payment-store
   *              subscription, observeCheckout()'s childList observer, or
   *              enableWatcher on a radio's `disabled` attribute.
   *
   * A fourth state — outstanding with nothing left to wake it — is the bug
   * this shape exists to prevent. `preselected` stays false while
   * announcements are suppressed, so the session can go on naming this
   * gateway and charging its surcharge while the buyer is shown another
   * method. Any new early return here needs to say which of the three it is.
   */
  function preselectOnce() {
    if (!data.preselect || preselected) return;
    var store = wp.data.select("wc/store/payment");
    // WAITING: the store subscription calls back when it exists.
    if (!store || !store.getActivePaymentMethod) return;
    // LANDED: the store has caught up with the click, or this was already ours.
    if (store.getActivePaymentMethod() === name) {
      finishPreselect();
      return;
    }
    // ABANDONED: clicked once and the store still does not name this method,
    // so the option refused the click. Stop holding the announcements back.
    if (preselectClicked) {
      finishPreselect();
      return;
    }
    var radio = document.getElementById("radio-control-wc-payment-method-options-" + name);
    if (!radio) {
      // ABANDONED: we were watching a radio and it is gone rather than
      // enabled, so checkout resolution withdrew this gateway — an
      // unavailable country or basket, say. Nothing will bring it back on its
      // own, and leaving it outstanding keeps the session on Two with its
      // surcharge while another method is displayed.
      if (enableWatchedRadio) {
        finishPreselect();
        return;
      }
      // WAITING: not rendered yet. observeCheckout() fires when it mounts.
      return;
    }
    // Rendered but disabled, which Blocks does while checkout state resolves.
    // `click()` on a disabled input is a no-op, so latching here would burn the
    // single attempt on a click that never happened and the branch above would
    // then give up for good.
    //
    // Returning alone is not enough, though: nothing already running is a
    // retry trigger for this. The store subscription fires on payment-store
    // changes and observeCheckout() watches childList only, but enabling an
    // input that is already in the DOM is an ATTRIBUTE change and need not
    // touch either. So watch that attribute directly, or the preselect stays
    // outstanding forever with announceActiveMethod() suppressed behind it.
    if (radio.disabled) {
      // WAITING: enableWatcher fires when `disabled` is removed.
      if (watchForEnable(radio)) return;
      // No MutationObserver to watch with. Fall through and spend the attempt
      // rather than suppress announcements indefinitely: giving up is worse
      // than preselecting, but hanging is worse than both.
    }
    preselectClicked = true;
    radio.click();
  }

  /** Whether the buy-button preselect has been asked for and not yet landed. */
  function preselectOutstanding() {
    return Boolean(data.preselect) && !preselected;
  }

  /**
   * The cart's surcharge is gated server-side on the chosen payment method, and
   * the session keeps whatever was last announced — so a reload with another
   * method selected would otherwise leave this gateway's fee on that cart.
   * Announced on change only, since each announcement is a cart request.
   */
  function announceActiveMethod() {
    // Ordering alone is not enough: the click's store update is not
    // synchronous, so an announcement between the click and the store
    // catching up would send {active:false} and race the {active:true} that
    // follows. Neither is awaited, and if the false one settles last the
    // server clears the chosen method and recalculates without the surcharge
    // while the tile shows this one selected. Nothing is suppressed for a
    // buyer who did not arrive through the button.
    if (preselectOutstanding()) return;
    var store = wp.data.select("wc/store/payment");
    if (!store || !store.getActivePaymentMethod) return;
    var active = store.getActivePaymentMethod() === name;
    if (active === announcedActive) return;
    var announced = announceChoice(active);
    if (!announced || !announced.then) return;
    announcedActive = active;
    announced.catch(function () {
      // Never sent, so never latched: the next change must try again.
      if (announcedActive === active) announcedActive = null;
    });
  }

  /**
   * Re-anchor if the checkout block ever replaces the row the control is
   * mounted on. React leaves nodes it did not create alone, so this is the
   * guard against a remount, not the ordinary path — the ordinary path is the
   * store subscription above and the tile's own mount effect.
   */
  function observeCheckout() {
    var root = document.querySelector("." + CHECKOUT_BLOCK_CLASS);
    if (!root || typeof window.MutationObserver !== "function") return;
    var watched = { childList: true, subtree: true };
    var observer = new window.MutationObserver(function () {
      // Mounting writes into this same subtree, and the controller re-inserts
      // its own affordances on every render — so an observer left connected
      // through the handler feeds itself forever.
      observer.disconnect();
      mount();
      // The payment step mounts later than bootstrap() runs, especially for a
      // guest who passes through address and shipping first, so the radio this
      // preselects may not exist yet (TWO-25800). This is the signal that it
      // has appeared. No poll and no timeout: a bound long enough to outlast a
      // buyer typing an address is not a bound, and a short one loses the
      // preselect on exactly the slow checkouts it was meant to survive.
      preselectOnce();
      observer.takeRecords();
      observer.observe(root, watched);
    });
    observer.observe(root, watched);
  }

  // Here the delivery address is the invoice one while "Use same address for
  // billing" is ticked, so a pick on it is remembered for the next page (ABN-644).
  if (typeof twoincAddressRoles !== "undefined") {
    twoincAddressRoles.deliveryIsInvoice = shippingIsBilling;
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", bootstrap);
  } else {
    bootstrap();
  }

  registry.registerPaymentMethod({
    name: name,
    label: element.createElement(Label, null),
    content: element.createElement(Content, null),
    edit: element.createElement(Content, null),
    ariaLabel: title,
    canMakePayment: function () {
      return true;
    },
    supports: {
      features: data.supports || ["products"]
    }
  });
})(window);
