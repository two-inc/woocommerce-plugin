// [DIAG TEMP TWO-27630] start: paints checkout capture state into a corner of the
// page so a CI failure screenshot shows why no order intent went out.
let twoincDiagTemp = {
  events: [],
  counts: {},
  inflight: {},
  count: function (key) {
    twoincDiagTemp.counts[key] = (twoincDiagTemp.counts[key] || 0) + 1;
  },
  /** Which request this URL is, by wc-ajax action or Store API route. */
  urlKey: function (url) {
    const text = String(url || "");
    const ajax = text.match(/wc-ajax=([a-z_]+)/);
    if (ajax) return "ajax:" + ajax[1];
    const rest = text.match(/wc\/store\/v1\/([a-z_\/-]+)/);
    if (rest) return "store:" + rest[1];
    return "other:" + text.replace(/^https?:\/\/[^/]+/, "").slice(0, 30);
  },
  /** Counts every request the page starts and ends, and keeps the open ones. */
  watchNetwork: function () {
    let next = 0;
    const begin = function (key) {
      const id = ++next;
      twoincDiagTemp.count("req " + key);
      twoincDiagTemp.inflight[id] = { key: key, at: Date.now() };
      return id;
    };
    const end = function (id, how) {
      const entry = twoincDiagTemp.inflight[id];
      if (!entry) return;
      delete twoincDiagTemp.inflight[id];
      twoincDiagTemp.count(how + " " + entry.key);
    };
    const open = XMLHttpRequest.prototype.open;
    XMLHttpRequest.prototype.open = function (method, url) {
      this.twoDiagKey = twoincDiagTemp.urlKey(url);
      return open.apply(this, arguments);
    };
    const send = XMLHttpRequest.prototype.send;
    XMLHttpRequest.prototype.send = function () {
      const id = begin(this.twoDiagKey);
      this.addEventListener("loadend", () => end(id, "end" + this.status));
      return send.apply(this, arguments);
    };
    if (typeof window.fetch === "function") {
      const fetch = window.fetch;
      window.fetch = function (input) {
        const id = begin(twoincDiagTemp.urlKey(input && input.url ? input.url : input));
        return fetch.apply(this, arguments).then(
          function (response) {
            end(id, "end" + response.status);
            return response;
          },
          function (error) {
            end(id, "fail");
            throw error;
          }
        );
      };
    }
  },
  /** The first two callers outside this file's own frame, for the trigger of a call. */
  caller: function () {
    return new Error().stack
      .split("\n")
      .slice(3, 6)
      .map(function (line) {
        return line.replace(/\s+at\s+/, "").replace(/\(?https?:\/\/[^)]*\/([^/)]+)\)?/, "$1");
      })
      .join("<")
      .slice(0, 150);
  },
  note: function (text) {
    const t = (Date.now() % 1000000) / 1000;
    twoincDiagTemp.events.push(t.toFixed(1) + " " + text);
    if (twoincDiagTemp.events.length > 22) twoincDiagTemp.events.shift();
  },
  state: function () {
    const cap = twoincCompanyCapture;
    const roles = twoincAddressRoles;
    const lines = [];
    const inst = Twoinc.getInstance();
    lines.push("cc=" + JSON.stringify(inst.customerCompany));
    [roles.invoice(), roles.delivery()].forEach(function (role) {
      lines.push(
        role +
          " name=" +
          JSON.stringify(cap.nameField(role).val()) +
          " num=" +
          JSON.stringify(cap.numberField(role).val()) +
          " tag=" +
          JSON.stringify(cap.nameField(role).attr(cap.PAIRING_ATTR)) +
          " ctry=" +
          roles.country(role) +
          " pin=" +
          cap.record(role).countryPrefix +
          " paired=" +
          cap.hasPairedCapture(role) +
          " other=" +
          cap.isFromAnotherCountry(role) +
          " mode=" +
          cap.modeFor(role)
      );
    });
    lines.push(
      "dIsI=" +
        roles.deliveryIsInvoice() +
        " invHolds=" +
        cap.invoiceHoldsCompany() +
        " dSrc=" +
        cap.deliveryIsOrderCompanySource() +
        " xCtry=" +
        cap.orderCompanyIsCrossCountry() +
        " ready=" +
        inst.isReadyApprovalCheck() +
        " ivl=" +
        !!inst.orderIntentCheck.interval +
        " inflight=" +
        inst.orderIntentCheck.inFlightSeq
    );
    const now = Date.now();
    lines.push(
      "counts " +
        Object.keys(twoincDiagTemp.counts)
          .sort()
          .map(function (key) {
            return key + "=" + twoincDiagTemp.counts[key];
          })
          .join(" ")
    );
    lines.push(
      "open " +
        Object.keys(twoincDiagTemp.inflight)
          .map(function (id) {
            const entry = twoincDiagTemp.inflight[id];
            return entry.key + "@" + Math.round((now - entry.at) / 1000) + "s";
          })
          .join(" ")
    );
    const store = window.wp && window.wp.data;
    const busy = store && store.select && store.select("wc/store/cart");
    if (busy && busy.isCustomerDataUpdating) {
      lines.push("custUpdating=" + busy.isCustomerDataUpdating());
    }
    return lines.concat(twoincDiagTemp.events).join("\n");
  },
  start: function () {
    if (twoincDiagTemp.timer || !document.querySelector(".wp-block-woocommerce-checkout")) return;
    twoincDiagTemp.watchNetwork();
    // Painted from an attribute through ::before, so no test text query can match it.
    const style = document.createElement("style");
    style.textContent = "#twoinc-diag-temp::before{content:attr(data-diag)}";
    document.head.appendChild(style);
    const box = document.createElement("div");
    box.id = "twoinc-diag-temp";
    box.setAttribute("aria-hidden", "true");
    box.style.cssText =
      "position:fixed;top:0;right:0;width:370px;max-height:100%;overflow:hidden;margin:0;" +
      "padding:2px;font:9px/1.15 monospace;white-space:pre-wrap;word-break:break-all;" +
      "background:#ffe;color:#000;z-index:2147483647;pointer-events:none;opacity:0.92";
    document.body.appendChild(box);
    twoincDiagTemp.timer = setInterval(function () {
      let text;
      try {
        text = twoincDiagTemp.state();
      } catch (e) {
        text = "diag error " + e + "\n" + twoincDiagTemp.events.join("\n");
      }
      box.setAttribute("data-diag", text);
    }, 300);
  }
};
// [DIAG TEMP TWO-27630] end

let twoincUtilHelper = {
  isAnyElementEmpty: function (values) {
    for (let i = 0; i < values.length; i++) {
      const v = values[i];
      if (!v || v.length === 0) {
        return true;
      }
    }

    return false;
  },

  /**
   * Normalise a checkout value to displayable text: null/undefined/whitespace-only -> ""
   * (TWO-25288). Whitespace-only matters because the company picker's empty option
   * label is a non-breaking space, which is otherwise truthy and invisible; `trim()`
   * covers it since its whitespace definition includes U+00A0.
   */
  blankToEmpty: function (value) {
    if (value === null || value === undefined) return "";
    return String(value).trim();
  },

  /**
   * Prefix marking an organisation number as internally minted by sole-trader
   * enrollment rather than issued by a company registry (TWO-25326) — a
   * protocol value, not something a buyer's own authorities would recognise,
   * so it must never be shown to them. Matched as a literal, case-sensitive
   * prefix only the backend mints; a real number merely containing these
   * characters elsewhere is not synthetic.
   */
  SYNTHETIC_NUMBER_PREFIX: "TWO:",

  /**
   * Whether an organisation number is internally minted and must not be shown
   * (TWO-25326). Empty is NOT synthetic — "no number yet" is a different
   * state from "must not be shown".
   */
  isSyntheticCompanyNumber: function (value) {
    return twoincUtilHelper
      .blankToEmpty(value)
      .startsWith(twoincUtilHelper.SYNTHETIC_NUMBER_PREFIX);
  },

  /**
   * Organisation number for DISPLAY only (TWO-25326): "" for a synthetic
   * identifier, so any "is there a number" truthiness check doubles as
   * suppression. The raw value still goes to `#company_id`, instance state
   * and the order-intent payload — only rendering to a human is filtered.
   */
  formatCompanyNumber: function (value) {
    if (twoincUtilHelper.isSyntheticCompanyNumber(value)) return "";
    return twoincUtilHelper.blankToEmpty(value);
  },

  /**
   * Compose "<label> (<number>)", number filtered through formatCompanyNumber
   * (TWO-25326). When the number resolves to nothing, the label is
   * returned bare rather than with empty parens.
   *
   * `label` is passed through untouched (not blank-collapsed): callers
   * disagree on contract — intent notices pass plain text for `.text()`,
   * the search dropdown passes the API's pre-highlighted markup, which the
   * panel rebuilds as nodes.
   */
  composeCompanyLabel: function (label, value) {
    const number = twoincUtilHelper.formatCompanyNumber(value);
    return label && number ? label + " (" + number + ")" : label;
  },

  /** composeCompanyLabel for a plain-text company name (TWO-25326). */
  formatCompanyLabel: function (name, value) {
    return twoincUtilHelper.composeCompanyLabel(twoincUtilHelper.blankToEmpty(name), value);
  },

  /** A wc-ajax proxy endpoint, by its key in the `api_proxy` bootstrap. */
  proxyUrl: function (key) {
    return (window.twoinc.api_proxy || {})[key] || "";
  },

  proxyCsrfToken: function () {
    return (window.twoinc.api_proxy || {}).csrf_token || "";
  },

  /** Backoff after a 429: the server's Retry-After, clamped, 60s when absent. */
  retryAfterMs: function (jqXHR) {
    let seconds = 0;
    if (jqXHR && typeof jqXHR.getResponseHeader === "function") {
      seconds = parseInt(jqXHR.getResponseHeader("Retry-After"), 10);
    }
    if (!(seconds > 0)) seconds = 60;
    return Math.min(seconds, 300) * 1000;
  },

  getUnsecuredHash: function (inp, seed) {
    if (!seed) seed = 0;
    let h1 = 0xdeadbeef ^ seed;
    let h2 = 0x41c6ce57 ^ seed;
    for (let i = 0, ch; i < inp.length; i++) {
      ch = inp.charCodeAt(i);
      h1 = Math.imul(h1 ^ ch, 2654435761);
      h2 = Math.imul(h2 ^ ch, 1597334677);
    }
    h1 = Math.imul(h1 ^ (h1 >>> 16), 2246822507) ^ Math.imul(h2 ^ (h2 >>> 13), 3266489909);
    h2 = Math.imul(h2 ^ (h2 >>> 16), 2246822507) ^ Math.imul(h1 ^ (h1 >>> 13), 3266489909);
    return 4294967296 * (2097151 & h2) + (h1 >>> 0);
  }
};

/**
 * Which checkout address plays which ROLE — invoice/billing vs
 * delivery/shipping, never "primary/secondary" (TWO-40). WooCommerce is
 * billing-first (`#billing_*` is both the always-shown form and the invoice
 * role); PrestaShop/Magento/Hyvä are shipping-first, so "the primary form"
 * ports wrong in both directions while a ROLE ports cleanly.
 *
 * All country/company reads feeding sole-trader chip visibility, signup/
 * token-mint calls and the address mirror go through here so they can't
 * resolve the role independently and disagree (documented root cause of
 * several PrestaShop bugs this ports from).
 *
 * The payment tile has no address fields of its own, so it reads
 * `invoice()` explicitly rather than "whichever form is on screen".
 */
let twoincAddressRoles = {
  /** WooCommerce field-name prefix of the address that is invoiced. */
  invoice: function () {
    return "billing";
  },

  /** WooCommerce field-name prefix of the address that is delivered to. */
  delivery: function () {
    return "shipping";
  },

  /** WooCommerce is billing-first, so the form the buyer meets first IS the invoice one. */
  primary: function () {
    return twoincAddressRoles.invoice();
  },

  /** `#`-prefixed selector of one field on a role's form. */
  field: function (role, name) {
    return "#" + role + "_" + name;
  },

  /** Live (not saved/session) value of one field on a role's form, trimmed. */
  value: function (role, name) {
    return (jQuery(twoincAddressRoles.field(role, name)).val() || "").trim();
  },

  /** One role's country, upper-cased, or "" when absent/unset (TWO-24867). */
  country: function (role) {
    return twoincAddressRoles.value(role, "country").toUpperCase();
  },

  /**
   * Whether the delivery address is part of this order at all. WooCommerce
   * keeps shipping fields in the DOM permanently, gated on "Ship to a
   * different address?"; unchecked, it ignores them on submit and uses
   * billing. Absence of the checkbox means the theme always shows the form, so
   * that's in-play.
   */
  deliveryFormIsInPlay: function () {
    const $toggle = jQuery("#ship-to-different-address-checkbox");
    return $toggle.length === 0 || $toggle.is(":checked");
  },

  /**
   * Whether the delivery address is also the invoice one: the Checkout
   * block's "Use same address for billing", which blocks-checkout.js answers.
   * The classic checkout has no such case, since it collects billing first.
   */
  deliveryIsInvoice: function () {
    return false;
  }
};

/**
 * The ONE write path for a captured company, and the guard that keeps a stale
 * organisation number from outliving the name it was captured with
 * (TWO-40).
 *
 * This state machine was the single most repeated bug source on the platform
 * this ports from — write-backs, mirror writes and sole-trader adoption each
 * grew their own copy of "set the number, set the name", and each one was
 * fixed separately, more than once. Three pieces, and they only work together:
 *
 *  1. A PAIRING TAG on the company-name field, recording which organisation
 *     number that particular name was captured under. On the next buyer input
 *     to the name field, a tag that is absent or no longer describes the
 *     name/number pair means the buyer has retyped the name and the number is
 *     stale — so the number is wiped along with the state that depends on it.
 *
 *  2. This SINGLE WRITE HELPER, which sets the number, the name and the tag in
 *     one call. That is not tidiness: any code that sets `#company_id` without
 *     coming through here leaves a pair the tag does not describe, and the
 *     guard wipes it on the buyer's very next keystroke. If a capture keeps
 *     vanishing, look for a raw `.val()` write first.
 *
 *  3. A PROVENANCE MARKER, separate from the tag, recording that a field's
 *     current value came from the plugin rather than from the buyer. The tag
 *     answers "is this pair still consistent"; provenance answers "is this
 *     still ours to overwrite", which is what the delivery-address mirror
 *     needs and what the tag cannot tell it.
 *
 *  4. The CAPTURE MODE — which of the three capture UIs the buyer is currently
 *     using. See the property's own comment.
 *
 * The name field moves with the control's mount (see `nameFieldSelector`).
 */
let twoincCompanyCapture = {
  /**
   * Capture state, one record per address ROLE. Keyed by role rather than held
   * flat so a control mounted on a second role cannot inherit the primary
   * role's pairing tag, provenance or capture mode.
   */
  records: {},

  /** The record for one role, created on first use. */
  record: function (role) {
    const key = role || twoincAddressRoles.primary();
    if (!twoincCompanyCapture.records[key]) twoincCompanyCapture.records[key] = { mode: "search" };
    return twoincCompanyCapture.records[key];
  },

  /**
   * Which of the three company-capture UIs is the buyer's ACTIVE input surface
   * (woocommerce-plugin PR #486): `'search'` (the registry search panel,
   * the default),
   * `'manual'` (the plain native `#billing_company`, reached only through
   * `enterManualCompanyEntry`) or `'sole_trader'` (the adopted/enrolled sole
   * trader, whose name the picker renders as its own selection — TWO-40).
   *
   * This replaces the runtime mutation of `window.twoinc.enable_company_search`
   * that used to stand in for it. That was an overload of the merchant's admin
   * setting onto a buyer-driven state, and it cost two live bugs: the search
   * widget vanishing on a payment-method switch, and `getCompanyName()` reading
   * the wrong field for an adopted sole trader (starving `isReadyApprovalCheck`
   * so no order intent ever fired). `enable_company_search` is now what its name
   * says — merchant configuration, write-once, never touched at runtime; its
   * real value reaches JS as `window.twoinc.company_search_location`, which
   * decides WHERE the one search control renders, never whether it is active.
   *
   * Distinct from `twoincSoleTrader.mode` (`'business' | 'sole_trader'`), which
   * tracks the CHIP the buyer picked. The two axes cross: a buyer can be
   * `twoincSoleTrader.mode === "business"` while this reads `'manual'`.
   *
   * This accessor is the PRIMARY role's mode; `modeFor`/`setModeFor` reach any
   * other role's.
   *
   * @type {'search'|'manual'|'sole_trader'}
   */
  get mode() {
    return twoincCompanyCapture.record().mode;
  },

  set mode(value) {
    twoincCompanyCapture.setModeFor(undefined, value);
  },

  modeFor: function (role) {
    return twoincCompanyCapture.record(role).mode;
  },

  setModeFor: function (role, value) {
    twoincCompanyCapture.record(role).mode = value;
    if ((role || twoincAddressRoles.primary()) === twoincAddressRoles.invoice()) {
      twoincCompanyCapture.syncManualEntryCarrier();
    }
  },

  /** POST key telling the server billing is in manual entry (TWO-26775). */
  MANUAL_ENTRY_KEY: "company_manual_entry",

  /** @returns {string} "1" while billing is in manual entry, else "" */
  manualEntryFlag: function () {
    return twoincCompanyCapture.modeFor(twoincAddressRoles.invoice()) === "manual" ? "1" : "";
  },

  /**
   * Keep the classic form's manual-entry flag current. A billing name with no
   * number reads the same whether the buyer typed it or the delivery address
   * mirrored it, so the server is told outright: under manual entry no other
   * role's number may go out with the order (TWO-26775).
   */
  syncManualEntryCarrier: function () {
    const form = document.querySelector('form[name="checkout"]');
    if (!form) return;
    let input = form.querySelector('input[name="' + twoincCompanyCapture.MANUAL_ENTRY_KEY + '"]');
    if (!input) {
      input = document.createElement("input");
      input.type = "hidden";
      input.name = twoincCompanyCapture.MANUAL_ENTRY_KEY;
      form.appendChild(input);
    }
    input.value = twoincCompanyCapture.manualEntryFlag();
  },

  /** Attribute holding the name/number pairing tag. */
  PAIRING_ATTR: "data-two-company-pairing",

  /** Attribute marking a value as plugin-written rather than buyer-typed. */
  PROVENANCE_ATTR: "data-two-plugin-written",

  /** The primary role's own hidden name carrier, live only in tile placement. */
  TILE_NAME_CARRIER: "#company_name",

  /**
   * In tile placement `#billing_company` is the buyer's own address line and
   * may hold a different company, so the capture keeps its own hidden carrier.
   * The tile hosts the primary role's control only.
   */
  nameFieldSelector: function (role) {
    const key = role || twoincAddressRoles.primary();
    return twoincSelectWooHelper.isTileLocation() && key === twoincAddressRoles.primary()
      ? twoincCompanyCapture.TILE_NAME_CARRIER
      : twoincAddressRoles.field(key, "company");
  },

  /** Both of a role's name carriers, since the placement decides which one is live on this page. */
  nameFieldSelectors: function (role) {
    const key = role || twoincAddressRoles.primary();
    const selectors = [twoincAddressRoles.field(key, "company")];
    if (key === twoincAddressRoles.primary()) {
      selectors.push(twoincCompanyCapture.TILE_NAME_CARRIER);
    }
    return selectors;
  },

  nameField: function (role) {
    return jQuery(twoincCompanyCapture.nameFieldSelector(role));
  },

  isNameField: function (element, role) {
    return jQuery(element).is(twoincCompanyCapture.nameFieldSelector(role));
  },

  /**
   * `#company_id` is registered server-side on the invoice role alone, so any
   * other role's number field resolves to markup that does not exist.
   */
  numberFieldSelector: function (role) {
    const key = role || twoincAddressRoles.primary();
    return key === twoincAddressRoles.invoice() ? "#company_id" : "#" + key + "_company_id";
  },

  numberField: function (role) {
    return jQuery(twoincCompanyCapture.numberFieldSelector(role));
  },

  /**
   * The tag describing one name/number pair.
   *
   * Both halves, not just the name: a tag keyed on the name alone would still
   * match after some other code path replaced the number behind it, which is
   * exactly the silent-stale-number case this exists to catch.
   *
   * The name is compared as text, not markup (TWO-27630). Entities are decoded,
   * because a Blocks cart store can hand back "A &amp; B" for a field holding
   * "A & B". Whitespace runs, no-break spaces included, count as one space.
   *
   * @param {*} companyName
   * @param {*} companyId
   * @returns {string}
   */
  pairingTag: function (companyName, companyId) {
    let name = twoincUtilHelper.blankToEmpty(companyName);
    if (name.indexOf("&") !== -1) {
      // A textarea parses its markup as text, so nothing in it can run.
      const decoder = document.createElement("textarea");
      decoder.innerHTML = name;
      name = decoder.value;
    }
    return (
      name
        .replace(/[\s\u00a0\u202f]+/g, " ")
        .trim()
        .toLowerCase() +
      "|" +
      twoincUtilHelper.blankToEmpty(companyId)
    );
  },

  /**
   * Whether this name and number may go out together: no tag on `role`'s name
   * field says otherwise. Only a tag recording THIS number under another name
   * proves the name moved under its number (TWO-27630), so only that refuses.
   * Every capture is tagged by `write()`, so an untagged pair, or one whose
   * number the tag does not record, carries no evidence either way and is
   * left to go out as it stands.
   */
  isPairedWith: function (role, companyName, companyId) {
    const tag = twoincCompanyCapture.nameField(role).attr(twoincCompanyCapture.PAIRING_ATTR);
    if (!tag || tag === twoincCompanyCapture.pairingTag(companyName, companyId)) return true;
    return tag.slice(tag.lastIndexOf("|") + 1) !== twoincUtilHelper.blankToEmpty(companyId);
  },

  /**
   * Write a captured company: number, name, pairing tag and provenance, in one
   * call. THE only sanctioned writer of the role's number field.
   *
   * @param {*} companyName
   * @param {*} companyId
   * @param {Object} [options]
   * @param {string} [options.country] country the capture belongs to; defaults
   *   to the invoice-role country the form currently holds
   * @param {string} [options.role] address role captured for; defaults to primary
   * @returns {void}
   */
  write: function (companyName, companyId, options) {
    const opts = options || {};
    const role = opts.role || twoincAddressRoles.primary();
    twoincDiagTemp.note("W " + role + " " + companyName + "|" + companyId + " c=" + opts.country); // [DIAG TEMP TWO-27630]
    twoincCompanyCapture.writeRole(companyName, companyId, opts, role);
    // Where the delivery address is also the invoice one, a delivery capture is
    // the invoice capture too, so it goes into the invoice carriers as well
    // (TWO-27630). Otherwise the number an earlier restore left there would go
    // out beside the name Blocks mirrors into billing. Second, so the invoice
    // write leaves `customerCompany` on this pair.
    if (role === twoincAddressRoles.delivery() && twoincAddressRoles.deliveryIsInvoice()) {
      twoincCompanyCapture.writeRole(
        companyName,
        companyId,
        Object.assign({}, opts, { country: opts.country || twoincAddressRoles.country(role) }),
        twoincAddressRoles.invoice()
      );
    }
  },

  /** `write()` for one role's carriers. */
  writeRole: function (companyName, companyId, opts, role) {
    // A delivery pick that is also the invoice address is the order's company
    // too, so the next page (the classic checkout among them) replays it
    // with its term chips (ABN-644).
    if (role === twoincAddressRoles.invoice() || twoincAddressRoles.deliveryIsInvoice()) {
      twoincCompanyCapture.rememberOnServer(
        companyName,
        companyId,
        opts.country || twoincAddressRoles.country(role)
      );
    }
    const name = twoincUtilHelper.blankToEmpty(companyName);
    const number = twoincUtilHelper.blankToEmpty(companyId);
    const $name = twoincCompanyCapture.nameField(role);
    const $number = twoincCompanyCapture.numberField(role);

    // Written only when the value actually moves. Re-assigning an input's
    // value to what it already holds resets the caret in some browsers, and
    // one caller of this helper is the retype guard, which runs while the
    // buyer has the caret in that very field.
    if (twoincUtilHelper.blankToEmpty($number.val()) !== number) $number.val(number);
    if (twoincUtilHelper.blankToEmpty($name.val()) !== name) $name.val(name);

    if (number) {
      $name.attr(twoincCompanyCapture.PAIRING_ATTR, twoincCompanyCapture.pairingTag(name, number));
      $name.attr(twoincCompanyCapture.PROVENANCE_ATTR, "1");
      $number.attr(twoincCompanyCapture.PROVENANCE_ATTR, "1");
    } else {
      // A name with no number is not a pair; manual entry captures that.
      twoincCompanyCapture.forgetPairing(role);
    }

    // Pin the country alongside the number so the pair can never be assembled
    // from two different moments (TWO-25333); only on a capturing write, and
    // on EVERY role's own record — `deliveryIsOrderCompanySource()` below
    // reads the delivery role's own pin when it becomes the fallback source.
    if (number) {
      twoincCompanyCapture.record(role).countryPrefix =
        opts.country || twoincAddressRoles.country(role);
    }

    // `buyer.company` on the order intent is billing (invoice) first,
    // shipping (delivery) only as a fallback when billing has captured no
    // company number at all (TWO-40).
    const instance = Twoinc.getInstance();
    if (role === twoincAddressRoles.invoice()) {
      // RAW `companyName`/`companyId` onto the record, exactly as before this
      // rule existed — this branch is unconditional, invoice always wins.
      instance.customerCompany.company_name = companyName;
      instance.customerCompany.organization_number = companyId;
      if (number) {
        instance.customerCompany.country_prefix = opts.country || twoincAddressRoles.country(role);
      } else {
        // Billing just lost its capture — shipping may now qualify as the
        // fallback. A qualifying shipping capture overrides the blanks just
        // written above; nothing qualifying leaves them blank with
        // `country_prefix` untouched, same invariant as before this rule.
        twoincCompanyCapture.syncOrderCompany();
      }
    } else if (
      !twoincCompanyCapture.invoiceHoldsCompany() &&
      twoincCompanyCapture.deliveryFormExistsAndInPlay()
    ) {
      // The fallback role's own write reaches the order intent only while
      // billing has nothing AND the shipping form is genuinely part of this
      // order (TWO-40) — same RAW-onto-record, country-pinned-only-on-capture
      // shape as the invoice branch above. Not gated on `hasCapture(delivery)`
      // itself: a CLEARING write (no number) must still blank
      // `customerCompany` when shipping was the source a moment ago.
      instance.customerCompany.company_name = companyName;
      instance.customerCompany.organization_number = companyId;
      if (number) {
        instance.customerCompany.country_prefix = opts.country || twoincAddressRoles.country(role);
      }
    }
  },

  /**
   * Is the delivery/shipping role currently the source `customerCompany`
   * should read from — billing has captured nothing, AND the shipping form
   * is genuinely part of this order (TWO-40)?
   *
   * Not merely present in the DOM (WooCommerce keeps shipping fields there
   * permanently) but in play (the "ship to a different address?" checkbox,
   * where present, is checked) and existing at all (a virtual/no-shipping
   * cart has no shipping country field for a capture to even attach a
   * country to).
   *
   * @returns {boolean}
   */
  deliveryIsOrderCompanySource: function () {
    if (twoincCompanyCapture.invoiceHoldsCompany()) return false;
    return (
      twoincCompanyCapture.deliveryFormExistsAndInPlay() &&
      twoincCompanyCapture.hasPairedCapture(twoincAddressRoles.delivery())
    );
  },

  /**
   * Structural half of `deliveryIsOrderCompanySource()` — the shipping form
   * genuinely exists and is part of this order — WITHOUT asking whether it
   * currently holds a capture. `write()`'s own delivery-role branch needs
   * this half alone: a CLEARING write (no number) must still be allowed to
   * blank `customerCompany` when shipping was the source a moment ago, which
   * a `hasCapture(delivery)` gate would refuse the instant the clear itself
   * makes that false.
   *
   * @returns {boolean}
   */
  deliveryFormExistsAndInPlay: function () {
    const delivery = twoincAddressRoles.delivery();
    return (
      jQuery(twoincAddressRoles.field(delivery, "country")).length > 0 &&
      twoincAddressRoles.deliveryFormIsInPlay()
    );
  },

  /**
   * Re-derive `customerCompany` from whichever role currently qualifies as
   * the order-intent source, for every caller that mutates a role's capture
   * WITHOUT going through `write()` (manual-entry toggles, a country change,
   * the "ship to a different address?" checkbox) — `write()`'s own callers
   * get this inline, above, with the RAW value it was actually passed;
   * everyone else reads it back off the DOM.
   */
  syncOrderCompany: function () {
    const instance = Twoinc.getInstance();
    const invoice = twoincAddressRoles.invoice();
    // Read the DOM, not the cached `hasCapture()` truth from before this call:
    // a caller reaching this (a deferred re-read, a country change, a
    // checkbox toggle) may run after something wrote straight to the DOM
    // without going through `write()`, so `customerCompany` itself cannot be
    // trusted as the read source here.
    // Live, same as the invoice-only `getCompanyData()` this generalises:
    // country is read off the field, not the pin `write()` records, so a
    // country the buyer changed after capturing without re-searching is
    // reflected here rather than replayed from an earlier moment.
    // Through `sendablePair()`, as the place-order payload is, so the two never
    // send different pairs (TWO-27630).
    const source = twoincCompanyCapture.hasPairedCapture(invoice)
      ? invoice
      : twoincCompanyCapture.deliveryIsOrderCompanySource()
        ? twoincAddressRoles.delivery()
        : null;
    if (!source) {
      instance.customerCompany.company_name = "";
      instance.customerCompany.organization_number = "";
      return;
    }
    const pair = twoincCompanyCapture.sendablePair(source);
    instance.customerCompany.company_name = pair.company_name;
    instance.customerCompany.organization_number = pair.organization_number;
    instance.customerCompany.country_prefix = twoincAddressRoles.country(source);
  },

  /**
   * Does billing hold a company of its own: a capture, or manual entry? Either
   * keeps the delivery role's number off the order, so a manual name never goes
   * out with another role's number (TWO-26775). Read off the mode, not the
   * name: a delivery address the checkout mirrors into billing brings a name
   * with no number too.
   *
   * @returns {boolean}
   */
  invoiceHoldsCompany: function () {
    const invoice = twoincAddressRoles.invoice();
    return (
      twoincCompanyCapture.hasPairedCapture(invoice) ||
      twoincCompanyCapture.modeFor(invoice) === "manual"
    );
  },

  /**
   * A role's capture as it may be sent: the name, and the number only while
   * the name is still the one it was captured with (TWO-27630). Blocks can
   * move a name under its number with a bare assignment. The order intent and
   * the place-order payload both read through here, so they send one pair.
   *
   * @returns {{company_name: string, organization_number: string}}
   */
  sendablePair: function (role) {
    const name = twoincUtilHelper.blankToEmpty(twoincCompanyCapture.nameField(role).val());
    const number = twoincUtilHelper.blankToEmpty(twoincCompanyCapture.numberField(role).val());
    return {
      company_name: name,
      organization_number:
        number && twoincCompanyCapture.isPairedWith(role, name, number) ? number : ""
    };
  },

  /** Whether a role holds a capture it may send: a number still paired with its name. */
  hasPairedCapture: function (role) {
    return twoincCompanyCapture.sendablePair(role).organization_number !== "";
  },

  /**
   * Has Two captured a company — a registry pick or an adopted sole trader?
   *
   * Keyed on the org number rather than the name: manual entry captures a name
   * alone, and it is the number that makes a capture Two's rather than
   * WooCommerce's own field content.
   *
   * @returns {boolean}
   */
  hasCapture: function (role) {
    return twoincUtilHelper.blankToEmpty(twoincCompanyCapture.numberField(role).val()) !== "";
  },

  /**
   * The country a role's capture was made under: the pin `write()` records
   * beside every captured number. Empty where the role holds no capture, and
   * for a sole-trader number: Two mints that one rather than a country's
   * register, and the sole-trader flow owns what a country change does to it.
   *
   * Every capture is pinned: `write()` pins each one, and the restore drops a
   * delivery number the page was rendered holding rather than leave it
   * unpinned. A blank pin therefore only comes from a capture made while the
   * role's country field was empty or absent: the order-pay page, which has
   * none, or a search, which cannot run without one.
   *
   * @returns {string}
   */
  capturedCountry: function (role) {
    if (!twoincCompanyCapture.hasCapture(role)) return "";
    if (twoincUtilHelper.isSyntheticCompanyNumber(twoincCompanyCapture.numberField(role).val())) {
      return "";
    }
    return twoincUtilHelper
      .blankToEmpty(twoincCompanyCapture.record(role).countryPrefix)
      .toUpperCase();
  },

  /**
   * Was this role's capture made under a country its address has since left
   * (TWO-26286)? Only two known countries that differ count, the same rule as
   * `countryDidChange()`.
   *
   * Asked of the capture rather than of a country event, because not every
   * country move arrives as one: block checkout writes the country into the
   * classic fields with no `change` at all.
   *
   * @returns {boolean}
   */
  isFromAnotherCountry: function (role) {
    const captured = twoincCompanyCapture.capturedCountry(role);
    const current = twoincAddressRoles.country(role);
    return !!captured && !!current && captured !== current;
  },

  /**
   * Would the order intent pair its company number with a country other than
   * the one that number was captured under (TWO-26286)?
   *
   * Judged on `customerCompany`, the record the request body is built from,
   * against every role whose number field holds that number: true when a
   * holder's pin names another country and no holder's names this one. A
   * holder with no pin (see `capturedCountry()` for when that can happen) is
   * not evidence either way, the same rule as `isFromAnotherCountry()`.
   *
   * @returns {boolean}
   */
  orderCompanyIsCrossCountry: function () {
    const company = Twoinc.getInstance().customerCompany || {};
    const number = twoincUtilHelper.blankToEmpty(company.organization_number);
    if (!number) return false;
    const country = twoincUtilHelper.blankToEmpty(company.country_prefix).toUpperCase();
    const pins = [twoincAddressRoles.invoice(), twoincAddressRoles.delivery()]
      .filter(function (role) {
        return (
          twoincUtilHelper.blankToEmpty(twoincCompanyCapture.numberField(role).val()) === number
        );
      })
      .map(twoincCompanyCapture.capturedCountry)
      .filter(Boolean);
    return pins.length > 0 && pins.indexOf(country) === -1;
  },

  /** sessionStorage key holding the last capture mode and the pair it described. */
  CAPTURE_MODE_KEY: "twoincCaptureMode",

  /** Roles past the primary get their own key; the primary keeps the bare one. */
  captureModeKey: function (role) {
    const key = role || twoincAddressRoles.primary();
    return key === twoincAddressRoles.primary()
      ? twoincCompanyCapture.CAPTURE_MODE_KEY
      : twoincCompanyCapture.CAPTURE_MODE_KEY + "_" + key;
  },

  /**
   * Which capture UI produced the pair the fields hold RIGHT NOW.
   *
   * The chip alone does not answer it: switching into sole-trader mode clears
   * nothing, so an earlier pick stays on the fields for the whole signup round
   * trip. Adoption is the discriminator — until one lands, the pair still
   * belongs to the mode `savedCaptureMode` holds.
   *
   * @returns {string}
   */
  capturedMode: function (role) {
    const mode = twoincCompanyCapture.modeFor(role);
    const soleTrader = twoincCompanyCapture.soleTraderFor(role);
    if (!soleTrader || soleTrader.mode !== "sole_trader") return mode;
    if (soleTrader.soleTraderAdopted) return "sole_trader";
    return soleTrader.savedCaptureMode === null ? mode : soleTrader.savedCaptureMode;
  },

  /**
   * Every role's own sole-trader controller (TWO-40), registered by
   * `TwoCompanySearch`'s constructor. Each `TwoCompanySearch` instance owns an
   * independent controller (own mode, flight, adoption state) — this is the
   * lookup that lets role-keyed helpers like `capturedMode` reach the right
   * one without every caller threading a `TwoCompanySearch` instance through.
   */
  soleTraderRegistry: {},

  /**
   * The `TwoCompanySearch` control that owns each address role, registered by
   * the control itself. Role-scoped code reached from outside a control (a
   * retype guard bound by role, not by instance) needs the RIGHT instance's
   * surfaces, and there is more than one control on the page.
   */
  controllerRegistry: {},

  /**
   * Every id a company capture writes, asked of the controls that write them:
   * the payment tile mints its own input, so only the controls know them all.
   */
  capturedFieldIds: function () {
    const ids = [];
    const add = function (selector) {
      const id = twoincUtilHelper.blankToEmpty(selector).replace(/^#/, "");
      if (id !== "" && ids.indexOf(id) < 0) ids.push(id);
    };
    const registry = twoincCompanyCapture.controllerRegistry;
    Object.keys(registry).forEach(function (role) {
      add(registry[role].addressFieldSelector);
      add(registry[role].tileFieldSelector);
      add(twoincCompanyCapture.numberFieldSelector(role));
      twoincCompanyCapture.nameFieldSelectors(role).forEach(add);
    });
    return ids;
  },

  /** Debounced so an init-time clear followed by a restore sends only the settled pair. */
  REMEMBER_DEBOUNCE_MS: 300,

  rememberTimer: null,

  /** The pair the server already holds, seeded from what the page rendered. */
  rememberedPair: null,

  /**
   * Hand the captured company to the server, which keeps it for this buyer and
   * replays it — the browser keeps no copy, so no later cart can find one.
   *
   * @param {string} companyName
   * @param {string} companyId
   * @returns {void}
   */
  rememberOnServer: function (companyName, companyId, country) {
    // The cart's memory, and the order-pay page is not a cart.
    if (window.twoinc && window.twoinc.order_pay) return;
    const url = twoincUtilHelper.blankToEmpty(window.twoinc && window.twoinc.remember_company_url);
    if (url === "") return;
    const name = twoincUtilHelper.blankToEmpty(companyName);
    const number = twoincUtilHelper.blankToEmpty(companyId);
    // Remembered with its country, so a replay is never paired with another (TWO-26286).
    const capturedIn = number ? twoincUtilHelper.blankToEmpty(country).toUpperCase() : "";
    if (twoincCompanyCapture.rememberedPair === null) {
      const rendered = twoincDomHelper.rememberedCompany();
      twoincCompanyCapture.rememberedPair = [
        rendered.billing_company,
        rendered.company_id,
        rendered.country
      ].join("\u0000");
    }
    const pair = [name, number, capturedIn].join("\u0000");
    if (pair === twoincCompanyCapture.rememberedPair) return;
    twoincCompanyCapture.rememberedPair = pair;
    window.clearTimeout(twoincCompanyCapture.rememberTimer);
    twoincCompanyCapture.pendingRemember = {
      url: url,
      data: {
        csrf_token: twoincUtilHelper.proxyCsrfToken(),
        company_id: number,
        company_name: name,
        country: capturedIn
      }
    };
    if (!twoincCompanyCapture.rememberFlushBound) {
      twoincCompanyCapture.rememberFlushBound = true;
      window.addEventListener("pagehide", twoincCompanyCapture.flushRemember);
    }
    twoincCompanyCapture.rememberTimer = window.setTimeout(function () {
      const pending = twoincCompanyCapture.pendingRemember;
      twoincCompanyCapture.pendingRemember = null;
      if (pending) jQuery.ajax({ type: "POST", url: pending.url, data: pending.data });
    }, twoincCompanyCapture.REMEMBER_DEBOUNCE_MS);
  },

  /** @type {Object|null} the write the debounce still holds: its url and data */
  pendingRemember: null,

  rememberFlushBound: false,

  /**
   * Send a write the debounce still holds as the page goes. A reload inside
   * the debounce would otherwise replay the cart's previous company, number
   * included, over a buyer who had just let it go (TWO-26775).
   */
  flushRemember: function () {
    const pending = twoincCompanyCapture.pendingRemember;
    if (!pending) return;
    twoincCompanyCapture.pendingRemember = null;
    window.clearTimeout(twoincCompanyCapture.rememberTimer);
    if (
      navigator.sendBeacon &&
      navigator.sendBeacon(pending.url, new URLSearchParams(pending.data))
    )
      return;
    jQuery.ajax({ type: "POST", url: pending.url, data: pending.data });
  },

  /** The control owning one role, falling back on the primary role's. */
  controllerFor: function (role) {
    const registry = twoincCompanyCapture.controllerRegistry;
    return registry[role || twoincAddressRoles.primary()] || registry[twoincAddressRoles.primary()];
  },

  soleTraderFor: function (role) {
    const key = role || twoincAddressRoles.primary();
    return twoincCompanyCapture.soleTraderRegistry[key] || null;
  },

  /**
   * Record which capture UI produced the company now on the form, against the
   * pair it describes, so a later restore can read the mode back rather than
   * infer it. Nothing about a captured value carries that fact: a `TWO:`
   * organisation number is minted for registered companies in some countries
   * too, so its shape says nothing about how the buyer was captured.
   *
   * A restored sole trader leaves the capture axis at `search` — that is what
   * `enableCompanySearch()` gates on — so adoption is what carries the fact
   * forward across a second return.
   */
  rememberCaptureMode: function (role) {
    sessionStorage.setItem(
      twoincCompanyCapture.captureModeKey(role),
      JSON.stringify({
        mode: twoincCompanyCapture.capturedMode(role),
        tag: twoincCompanyCapture.pairingTag(
          twoincCompanyCapture.nameField(role).val(),
          twoincCompanyCapture.numberField(role).val()
        )
      })
    );
  },

  /**
   * The recorded capture mode for one name/number pair, `""` when none was
   * recorded for it. Tag-matched, so a record left behind by a different
   * company can never be read as describing the one being restored.
   */
  recallCaptureMode: function (companyName, companyId, role) {
    const raw = sessionStorage.getItem(twoincCompanyCapture.captureModeKey(role));
    if (!raw) return "";
    let record;
    try {
      record = JSON.parse(raw);
    } catch (e) {
      return "";
    }
    if (!record || record.tag !== twoincCompanyCapture.pairingTag(companyName, companyId)) {
      return "";
    }
    return twoincUtilHelper.blankToEmpty(record.mode);
  },

  /** Drop the pairing tag and both provenance markers. */
  forgetPairing: function (role) {
    twoincCompanyCapture
      .nameField(role)
      .removeAttr(twoincCompanyCapture.PAIRING_ATTR)
      .removeAttr(twoincCompanyCapture.PROVENANCE_ATTR);
    twoincCompanyCapture.numberField(role).removeAttr(twoincCompanyCapture.PROVENANCE_ATTR);
  },

  /** Whether a field still holds the value the plugin wrote into it. */
  isPluginWritten: function ($field) {
    return $field.attr(twoincCompanyCapture.PROVENANCE_ATTR) === "1";
  },

  /**
   * Buyer input on the company-name field: drop a now-stale organisation
   * number and the state that depends on it. Bound to `input`/`change`,
   * which only fire for a real buyer edit (plugin writes go through `.val()`,
   * which dispatches no event).
   *
   * Deliberately does NOT wipe the address fields — the registry address is
   * stale but is also the only address on the form, and destroying it
   * mid-keystroke costs more than a stale line. The role's registry-address
   * provenance is
   * cleared instead, tidied up on the next manual-entry switch or country
   * change.
   *
   * @returns {boolean} whether a stale capture was dropped
   */
  guardCompanyRetype: function (role) {
    const $name = twoincCompanyCapture.nameField(role);
    const $number = twoincCompanyCapture.numberField(role);
    const number = twoincUtilHelper.blankToEmpty($number.val());

    // The buyer's own typing, whatever else follows.
    $name.removeAttr(twoincCompanyCapture.PROVENANCE_ATTR);

    // Manual entry captures a name alone by design — nothing stale to drop.
    if (!number) {
      $name.removeAttr(twoincCompanyCapture.PAIRING_ATTR);
      return false;
    }

    const expected = twoincCompanyCapture.pairingTag($name.val(), number);
    if ($name.attr(twoincCompanyCapture.PAIRING_ATTR) === expected) return false;

    twoincCompanyCapture.write($name.val(), "", { role: role });

    // `write()` above already recomputed `customerCompany` (billing-first,
    // shipping-fallback), so a retype on EITHER role can change what the
    // order intent sees — re-check it regardless of which role this is.
    Twoinc.getInstance().getApproval();

    // The retyped role's own surfaces — its address provenance and its own
    // number label.
    Twoinc.getInstance().addressStateFor(role).registryApplied = false;

    // `#company_id` visibility depends on the value just cleared
    // (TWO-25326); the verdict on screen was about the company just uncaptured.
    twoincDomHelper.clearIntentVerdicts();
    twoincDomHelper.toggleBusinessFields();
    twoincCompanyCapture.controllerFor(role).renderCompanySummary();
    return true;
  }
};

/**
 * Company capture control: the anchored popover from
 * `assets/js/company-search-panel.js` — vendored verbatim from the Magento
 * plugin, where it is maintained — plus everything WooCommerce-specific around
 * it: the transport, the chips' meaning, the two mount points, manual entry and
 * the read-only number label.
 *
 * DOM ORDER IS THE DESIGN. The panel is a real child of the wrapper around the
 * company-name input, with exactly three children of its own — search row,
 * results host, mode chips — so the browser's own tab order walks the control
 * the way it reads and no key handling is needed to make Tab behave.
 */
class TwoCompanySearch {
  /**
   * Every DOM id and class this control builds or owns is an option, so a
   * second instance on the same page owns its own nodes rather than reusing
   * the first's.
   *
   * @param {Object} [options]
   * @param {string} [options.role] address role this control captures for.
   * @param {string} [options.addressFieldSelector] company-name input in the
   *   address form.
   * @param {string} [options.tileFieldSelector] company-name input this class
   *   builds inside the payment tile.
   * @param {string} [options.searchCompanyBtnId] id of the link back into search.
   * @param {string} [options.tileRowId] id of the row built inside the tile slot.
   * @param {string} [options.companySummaryId] id of the company-number label;
   *   brand overlays style it by that name (TWO-25288).
   * @param {string} [options.companySearchTileSlotClass] class of the tile slot.
   * @param {string} [options.soleTraderSpinnerClass] class of the in-flight
   *   spinner — a class, not an id, so a fragment swap that orphans a duplicate
   *   host cannot leave one animating forever (TWO-40).
   * @param {string} [options.soleTraderSpinnerHostClass] class marking its host.
   * @param {string} [options.differentSoleTraderBtnId] id of the "select a
   *   different sole trader" link this instance's sole-trader controller owns.
   * @param {string} [options.soleTraderNoteSlotClass] class of the DOM node the
   *   signup-prompt note (and its in-flight/error state) renders into.
   */
  constructor(options) {
    options = options || {};
    this.role = options.role || twoincAddressRoles.primary();
    this.addressFieldSelector = options.addressFieldSelector || "#billing_company_display";
    this.tileFieldSelector = options.tileFieldSelector || "#twoinc_tile_company_name";
    this.searchCompanyBtnId = options.searchCompanyBtnId || "search_company_btn";
    this.tileRowId = options.tileRowId || "twoinc_tile_company_row";
    this.companySummaryId = options.companySummaryId || "twoinc_company_summary";
    this.companySearchTileSlotClass =
      options.companySearchTileSlotClass || "twoinc-company-search-tile-slot";
    this.differentSoleTraderBtnId =
      options.differentSoleTraderBtnId || "select_different_sole_trader_btn";
    this.soleTraderNoteSlotClass =
      options.soleTraderNoteSlotClass || "twoinc-sole-trader-note-slot";
    this.soleTraderSpinnerClass = options.soleTraderSpinnerClass || "twoinc-sole-trader-spinner";
    this.soleTraderSpinnerHostClass = options.soleTraderSpinnerHostClass || "twoinc-name-searching";

    // One sole-trader controller per instance, never a shared global (TWO-40):
    // `createSoleTraderController` closes over `this` for country/DOM reads
    // and owns this instance's own mode/flight/adoption state.
    this.soleTrader = createSoleTraderController(this);
    twoincCompanyCapture.soleTraderRegistry[this.role] = this.soleTrader;
    twoincCompanyCapture.controllerRegistry[this.role] = this;
  }

  /**
   * The mode-chips container INSIDE this instance's own panel.
   *
   * `company-search-panel.js` builds every panel's chip row under the same
   * literal class (`CompanySearchPanel.CLASSES.CHIPS`) regardless of which
   * `TwoCompanySearch` owns it, so a bare `jQuery('.' + CHIPS_CLASS)` matches
   * every mounted instance's row at once once a second instance exists. Scoped
   * through this instance's own field wrapper instead of the panel's private
   * DOM handle, which is not part of `CompanySearchPanel`'s public surface.
   *
   * @returns {jQuery}
   */
  modeChipsNode() {
    return jQuery(this.companyFieldSelector())
      .closest("." + this.fieldWrapClass)
      .find(".two-company-mode-chips");
  }

  /** This control's panel, built on first `attach()`. */
  panel = null;

  /** The Twoinc singleton, so a pick can be written onto it. */
  twoincInstance = null;

  /** The jqXHR of the search currently on the wire, and the bind it belongs to. */
  activeRequest = null;
  activeToken = null;

  /**
   * Hard ceiling on a single company-search request, ms (TWO-25232).
   * Deliberately wider than the backend's own retry envelope for the
   * upstream provider lookup — this is the backstop for a request that never
   * arrives, not for a slow-but-arriving one.
   */
  companySearchTimeoutMs = 30000;

  /**
   * Characters the buyer must type before company search runs (TWO-25288) —
   * the single source of this threshold: the panel's own gate and the
   * min-chars hint both read it, so the number shown and the number enforced
   * can't drift apart.
   */
  companySearchMinLength = 3;

  /** Debounce between the last keystroke and the request, ms. */
  companySearchDebounceMs = 300;

  /** Companies asked for per search. */
  companySearchLimit = 50;

  /** Shared class on every chip inside the panel. */
  modeChipClass = "two-company-mode-chip";
  /** The panel's own hide class (`CompanySearchPanel.CLASSES.HIDDEN`). */
  panelHiddenClass = "two-hidden";
  /** Root class of the panel's own popover node (`CompanySearchPanel`'s `PANEL_CLASS`). */
  panelClass = "two-company-dropdown";

  /** Class of the wrapper the panel anchors against. */
  fieldWrapClass = "two-company-field-wrap";

  /** Class toggled on the field wrap while the billing/shipping country falls outside the registry's coverage. */
  companySearchUnsupportedCountryClass = "twoinc-company-search-country-unsupported";

  /** The last `companySearchIsOffered()` answer, so the layout swaps on the change alone. */
  companySearchOffered = null;

  /** `window` is page-wide, so the viewport listener is bound at most once. */
  fieldWrapRefreshBound = false;
  fieldWrapRefreshTimer = null;

  /**
   * Sequence number of the most recently dispatched company-search request,
   * bumped by every country change too so a response for a country the buyer
   * has left cannot paint.
   */
  companySearchSeq = 0;

  /**
   * Backoff after a 429. Typing is the one route that can trip the limit
   * legitimately, and every further keystroke would otherwise fire into it and
   * hold the window open for the rest of the buyer's session.
   */
  companySearchBackoffUntil = 0;

  /**
   * The last billing country this page has acted on (TWO-24867/TWO-25326).
   * `null` until first seen; every setter goes through `countryDidChange`, so
   * none can leave this out of step with the field.
   */
  lastObservedCountry = null;

  /**
   * Whether this role's country was empty at its last notification
   * (TWO-27235). Set by `countryDidClear()`, and seeded true on a page that
   * loads with no country.
   */
  countryCleared = false;

  /**
   * Whether the search issued last had no country to run against
   * (TWO-27235), so its empty answer is worded as the missing country rather
   * than as a registry with no match. Only the last search issued ever
   * paints: the panel drops an answer it has already searched past.
   */
  lastSearchHadNoCountry = false;

  /** What the panel announces once a search answers. */
  searchResultsText(plural) {
    const text = window.twoinc && window.twoinc.text;
    if (plural) {
      return (
        (text && text.search_results_plural) ||
        "%1 results are available, use up and down arrow keys to navigate."
      );
    }
    return (
      (text && text.search_results_one) ||
      "1 result is available, use up and down arrow keys to navigate."
    );
  }

  companySearchUnavailableText() {
    return (
      (window.twoinc && window.twoinc.text && window.twoinc.text.company_search_unavailable) ||
      "Company search is temporarily unavailable. Please try again."
    );
  }

  /** What a search answers with no country selected (TWO-27235). */
  companySearchNoCountryText() {
    return (
      (window.twoinc && window.twoinc.text && window.twoinc.text.company_search_no_country) ||
      "Select your country above to search for your company."
    );
  }

  /**
   * Hint stating the search threshold (TWO-25288), the query field's
   * watermark. A fixed number rather than a countdown — the buyer is told what
   * the field needs, not how far off they are.
   */
  companySearchTooShortText() {
    const template =
      (window.twoinc && window.twoinc.text && window.twoinc.text.company_search_too_short) ||
      "Enter %d or more characters";
    // Matches gettext's positional form (`%1$d`) as well as bare `%d`: a
    // translator may reorder arguments via `#, php-format` placeholders. The
    // msgid itself stays `%d` — changing it would invalidate catalogues.
    return template.replace(/%(\d+\$)?d/, this.companySearchMinLength);
  }

  /**
   * Manual entry captures no company number, and Two's method requires one
   * that only the address-step lookup can capture — so with company search out
   * of the address area the chip is a dead end (TWO-25503).
   */
  manualEntryIsAvailable() {
    return window.twoinc.company_search_location === "address_area";
  }

  /** Label of the "Enter manually" mode chip (TWO-40). */
  enterManuallyText() {
    return (
      (window.twoinc && window.twoinc.text && window.twoinc.text.enter_manually) || "Enter manually"
    );
  }

  /** Label of the link back out of manual entry and into search. */
  searchCompanyText() {
    return (
      (window.twoinc && window.twoinc.text && window.twoinc.text.search_company) ||
      "Search for company"
    );
  }

  /**
   * Whether the control renders in the payment tile rather than the address
   * form. Only the primary role has a tile mount (TWO-40) — the tile row and
   * its input are built under one shared id, so a second instance answering
   * yes here would anchor its panel to the primary's tile input.
   */
  isTileLocation() {
    if (this.role !== twoincAddressRoles.primary()) return false;
    return window.twoinc.company_search_location === "payment_tile";
  }

  /** Selector of the input the panel is anchored to right now. */
  companyFieldSelector() {
    return this.isTileLocation() ? this.tileFieldSelector : this.addressFieldSelector;
  }

  // -------------------------------------------------------------- transport

  /**
   * The six-member transport the panel asks for. Split out so the panel stays
   * platform-free: it owns when to search, this owns how.
   */
  searchApi() {
    return {
      MIN_INPUT_LENGTH: this.companySearchMinLength,
      SEARCH_DEBOUNCE_MS: this.companySearchDebounceMs,
      minInputLengthMessage: () => {
        return this.companySearchTooShortText();
      },
      noResultsMessage: () => {
        if (this.lastSearchHadNoCountry) return this.companySearchNoCountryText();
        return (
          (window.wc_country_select_params && wc_country_select_params.i18n_no_matches) ||
          "No matches found"
        );
      },
      abortActiveRequest: (token) => {
        if (!this.activeRequest || this.activeToken !== token) return false;
        const request = this.activeRequest;
        this.activeRequest = null;
        this.activeToken = null;
        request.abort();
        return true;
      },
      searchCompanies: (params) => {
        return this.searchCompanies(params);
      }
    };
  }

  /**
   * Issue one company search.
   *
   * Resolves rather than rejects on every outcome: the panel distinguishes
   * "aborted" (paint nothing) from "unavailable" (say the search is down) from
   * a result set, and a rejection would collapse all three into one.
   *
   * @param {Object} params `{config, token, term, getCountryCode}`
   * @returns {Promise<Object>}
   */
  searchCompanies(params) {
    // Read per request, never captured when the panel was built (TWO-24867):
    // the panel outlives a country change on every path that does not rebuild
    // it, and a captured value searched the previous country's register while
    // the form said otherwise.
    const country = params.getCountryCode();
    // No country, no registry to ask (TWO-27235): nothing leaves the browser,
    // and the empty answer reads as the select-a-country sentence through
    // `noResultsMessage()`.
    this.lastSearchHadNoCountry = !country;
    if (!country) {
      return Promise.resolve({ items: [] });
    }
    // Defense in depth: the field is disabled the moment the
    // country falls outside the registry's coverage, but a request already
    // queued (debounce) before that landed must not reach the network.
    if (!this.companySearchCountryIsSupported()) {
      return Promise.resolve({ unavailable: true });
    }
    // Before the sequence bump: a search dropped during backoff must not
    // invalidate an in-flight one whose results are already on the wire.
    if (Date.now() < this.companySearchBackoffUntil) {
      return Promise.resolve({ unavailable: true });
    }
    const seq = ++this.companySearchSeq;
    const searchParams = new URLSearchParams({
      country: country,
      limit: this.companySearchLimit,
      offset: 0,
      q: params.term,
      csrf_token: twoincUtilHelper.proxyCsrfToken()
    });

    const request = jQuery.ajax({
      url: twoincUtilHelper.proxyUrl("company_search_url"),
      data: searchParams.toString(),
      dataType: "json",
      timeout: this.companySearchTimeoutMs
    });
    this.activeRequest = request;
    this.activeToken = params.token;

    return new Promise((resolve) => {
      request.done((data) => {
        if (seq !== this.companySearchSeq) {
          resolve({ aborted: true });
          return;
        }
        // `degraded` marks an HTTP 200 whose (near-empty) result set is
        // unreliable because the upstream provider lookup timed out. The field
        // may not be deployed yet, so absent must read as not degraded.
        if (data && data.degraded === true) {
          resolve({ unavailable: true });
          return;
        }
        resolve({ items: this.toResultItems(data) });
      });

      request.fail((jqXHR, textStatus) => {
        // An abort is routine — every keystroke supersedes the last search —
        // and must stay silent. A timeout or transport error must not: left
        // silent it renders as "no companies found", a wrong answer rather
        // than a missing one.
        if (textStatus === "abort" || seq !== this.companySearchSeq) {
          resolve({ aborted: true });
          return;
        }
        if (jqXHR && jqXHR.status === 429) {
          this.companySearchBackoffUntil = Date.now() + twoincUtilHelper.retryAfterMs(jqXHR);
        }
        resolve({ unavailable: true });
      });

      request.always(() => {
        if (this.activeRequest !== request) return;
        this.activeRequest = null;
        this.activeToken = null;
      });
    });
  }

  /**
   * Shape the search response into the rows the panel renders.
   *
   * @param {Object} response
   * @returns {Array<Object>}
   */
  toResultItems(response) {
    const items = [];
    const rawItems = response && Array.isArray(response.items) ? response.items : [];

    for (let i = 0; i < rawItems.length; i++) {
      const item = rawItems[i];
      // `national_identifier` is optional in the search response — the company
      // may have none in its home registry — and dropping the hit entirely
      // would remove a selectable company.
      const identifier =
        item.national_identifier && item.national_identifier.id
          ? String(item.national_identifier.id)
          : "";
      items.push({
        id: item.name,
        text: item.name,
        // TWO-25326: `identifier` stays raw on `company_id` — that is what
        // gets posted — while what the buyer READS goes through the shared
        // composer, which drops an internally minted number along with the
        // brackets that would otherwise be left empty around it. `highlight` is
        // the server's own pre-marked-up label, so it is passed through rather
        // than re-encoded; the plain name is the fallback for a response that
        // omits it.
        html: twoincUtilHelper.composeCompanyLabel(item.highlight || item.name || "", identifier),
        company_id: identifier,
        lookup_id: item.lookup_id,
        approved: false
      });
    }

    return items;
  }

  // ------------------------------------------------------------------ panel

  /**
   * Build the panel, or re-point the existing one at the current mount.
   *
   * One panel per control: the mount moves between the address form and the
   * payment tile, and the panel's own `fieldSelector` is what carries that, so
   * rebuilding would leave the control with two anchors.
   *
   * @returns {Object|null} the panel, or null where the script did not load
   */
  ensurePanel() {
    if (typeof window.TwoCompanySearchPanel !== "function") return null;

    if (!this.panel) {
      this.panel = new window.TwoCompanySearchPanel({
        fieldSelector: this.companyFieldSelector(),
        config: {},
        search: this.searchApi(),
        translate: (text) => {
          return this.translatePanelText(text);
        },
        getCountryCode: () => {
          return this.currentCountry();
        },
        getChips: () => {
          return this.chips();
        },
        isChipVisible: (mode) => {
          return this.isChipVisible(mode);
        },
        getSelectedMode: () => {
          return this.selectedMode();
        },
        onSelect: (item) => {
          this.onPick(item);
        },
        getDisplayText: () => {
          return twoincUtilHelper.blankToEmpty(twoincCompanyCapture.nameField(this.role).val());
        },
        onExitManualEntry: () => {
          this.exitManualCompanyEntry();
        },
        // A popover closed over a sole-trader detour that adopted nothing, with nothing left in
        // flight, hands the mode back to the stored capture (TWO-26775).
        onClose: () => {
          this.soleTrader.settleUnadopted();
        }
      });
    } else {
      this.panel.fieldSelector = this.companyFieldSelector();
    }

    return this.panel;
  }

  /**
   * The panel's own source strings, mapped onto this plugin's localised text.
   * Keyed on the English string because the panel is vendored verbatim and
   * carries no message ids of its own.
   *
   * @param {string} text
   * @returns {string}
   */
  translatePanelText(text) {
    const map = {
      "Search for company": this.searchCompanyText(),
      "Company search is unavailable right now. Please try again shortly.":
        this.companySearchUnavailableText(),
      // WordPress catalogues carry %d, the shared panel interpolates %1.
      "%1 results are available, use up and down arrow keys to navigate.": this.searchResultsText(
        true
      ).replace("%d", "%1"),
      "1 result is available, use up and down arrow keys to navigate.":
        this.searchResultsText(false)
    };
    return map[text] || text;
  }

  /**
   * Point the panel at whatever host is current and build it there.
   *
   * Called from every path that can have replaced the host: `initialize()` and
   * its retry, `updated_checkout`, the tile rebuild, and the returns from
   * manual entry and sole-trader mode. Idempotent — the panel adopts a panel
   * already in the wrapper rather than building a second one.
   *
   * @param {Twoinc} [twoincInstance]
   * @returns {Object|null} the panel
   */
  attach(twoincInstance) {
    if (twoincInstance) this.twoincInstance = twoincInstance;

    const panel = this.ensurePanel();
    if (!panel) return null;

    // Binding would leave a combobox, every mode inside it withdrawn, over the
    // only field the buyer can name their company in.
    if (!this.companySearchIsOffered()) {
      panel.unmount();
      this.syncCompanySearchAvailability();
      return null;
    }

    panel.bind();
    // The gate is answered page-wide and can already be resolved before this
    // control has a panel to carry it, and nothing re-asks without a country
    // change.
    this.syncCompanySearchAvailability();
    this.syncFieldWrapMetrics();
    this.bindFieldWrapRefresh();
    twoincDomHelper.toggleTooltip(this.companyFieldSelector(), window.twoinc.text.tooltip_company);
    return panel;
  }

  /**
   * Pin the panel's drop point to the INPUT's own height.
   *
   * The panel is positioned against the wrapper, which also carries the
   * sole-trader link in normal flow — so a `100%` anchor drops the panel a
   * link-height too low the moment one is adopted.
   *
   * Width is never pinned here. A measured width latches: it only re-runs on
   * a re-attach or a viewport resize, so any layout change that widens the
   * wrapper's parent without either — a checkout column settling after the
   * tile is built — left the control and its panel stuck at the old, narrower
   * pixel value. The stylesheet sizes the input off the wrapper instead, so
   * the two agree at every width with nothing to go stale.
   */
  syncFieldWrapMetrics() {
    const $field = jQuery(this.companyFieldSelector());
    const $wrap = $field.closest("." + this.fieldWrapClass);
    if (!$field.length || !$wrap.length) return;

    const el = $wrap.get(0);
    const height = $field.outerHeight();
    if (height) el.style.setProperty("--two-company-input-height", height + "px");
    else el.style.removeProperty("--two-company-input-height");
  }

  /**
   * Keep that pin current across a viewport change, not only on the next
   * re-bind — a buyer who rotates a tablet without typing would otherwise see
   * the panel drift off the field.
   */
  bindFieldWrapRefresh() {
    if (this.fieldWrapRefreshBound) return;
    this.fieldWrapRefreshBound = true;
    jQuery(window).on("resize.twoCompanyWrap orientationchange.twoCompanyWrap", () => {
      clearTimeout(this.fieldWrapRefreshTimer);
      this.fieldWrapRefreshTimer = setTimeout(() => this.syncFieldWrapMetrics(), 150);
    });
  }

  // ------------------------------------------------------------------ chips

  /**
   * The three capture modes, in the order PrestaShop offers them. Rebuilt on
   * every sync rather than mutated, so a chip cannot outlive the mode it means.
   */
  chips() {
    const cfg = this.soleTrader.config();

    return [
      {
        mode: "registered",
        text: (cfg.text && cfg.text.registered_business) || "Registered company",
        onActivate: () => {
          this.onRegisteredChip();
        }
      },
      {
        mode: "soletrader",
        text: (cfg.text && cfg.text.sole_trader) || "Sole trader",
        onActivate: () => {
          this.soleTrader.onModeChipClick("sole_trader");
        }
      },
      {
        mode: "manual",
        text: this.enterManuallyText(),
        onActivate: () => {
          this.activateManualEntry();
        }
      }
    ];
  }

  /**
   * Sole trader is offered only where the registry does not already register
   * them; manual entry only where a captured number is not required.
   *
   * @param {string} mode
   * @returns {boolean}
   */
  isChipVisible(mode) {
    if (mode === "soletrader") return this.soleTrader.isAvailable();
    if (mode === "manual") return this.manualEntryIsAvailable();
    if (mode === "registered") return this.registeredSearchIsAvailable();
    return true;
  }

  /**
   * Whether the ordinary registry search should be offered for the current
   * billing/shipping country — the search-side counterpart of
   * `soleTrader.isAvailable()`. Kicks off the one page-wide fetch on first
   * ask; fails open (reads as available) until that fetch has a definitive
   * answer, so a slow or failed lookup never hides the control over a
   * country it may well support.
   *
   * @returns {boolean}
   */
  registeredSearchIsAvailable() {
    twoincSupportedSearchCountries.ensureFetched();
    return this.companySearchCountryIsSupported();
  }

  /**
   * Passive read of the same answer, with no side effect of its own.
   * Used by the transport-level guards below: by the time a
   * search can even fire the field is already attached, which is what
   * triggers the one page-wide fetch — those call sites reading the answer
   * a second time must not each risk kicking off a fetch of their own.
   *
   * @returns {boolean}
   */
  companySearchCountryIsSupported() {
    return twoincSupportedSearchCountries.isSupported(this.currentCountry());
  }

  /**
   * Whether the search control is offered for this role's country at all.
   * No means no panel rather than a narrower one: the buyer gets
   * the plain company field, which is the one that posts.
   */
  companySearchIsOffered() {
    const country = this.currentCountry();
    // No country is not an excluded one (TWO-27235): the control stays, and
    // a search there asks for a country instead of the row going.
    if (country && !twoincSupportedBuyerCountries.isSupported(country)) return false;
    if (this.companySearchCountryIsSupported()) return true;
    // Pending reads as offered, as the registry gate's own null does: an
    // answer that may restore the control is not worth a visible teardown.
    return this.soleTrader.isAvailable() || this.soleTrader.availabilityIsPending();
  }

  /** Edge-triggered: the first answer only records itself. */
  syncCompanySearchOffered() {
    const offered = this.companySearchIsOffered();
    const known = this.companySearchOffered !== null;
    if (this.companySearchOffered === offered) return;
    this.companySearchOffered = offered;
    if (known) twoincDomHelper.toggleBusinessFields();
  }

  /**
   * Withdraw the registry search once the country falls outside the registry's
   * coverage, and restore it once the country is back inside. The field never
   * carries the native `disabled` flag — a buyer must always be able to type a
   * company name.
   */
  syncCompanySearchAvailability() {
    const available = this.registeredSearchIsAvailable();
    jQuery(this.companyFieldSelector())
      .closest("." + this.fieldWrapClass)
      .toggleClass(this.companySearchUnsupportedCountryClass, !available);
    if (this.panel) this.panel.setDisabled(!available);
    this.syncModeChips();
    this.syncCompanySearchOffered();
  }

  /**
   * Which chip reads as selected. The two mode axes cross — a buyer can be in
   * `business` sole-trader mode while the capture mode is `manual` — so this
   * resolves them in one place rather than letting each chip decide.
   *
   * @returns {string}
   */
  selectedMode() {
    if (twoincCompanyCapture.modeFor(this.role) === "manual") return "manual";
    if (this.soleTrader.mode === "sole_trader") return "soletrader";
    return "registered";
  }

  /**
   * "Registered company". Refused while sole-trader mode is still DECIDING
   * what it is: acting mid-wait races the flight/popup's own resolution, which
   * could silently reassert or drop what the click just tried to undo.
   */
  onRegisteredChip() {
    // On the CLICK, which is the only event Enter and Space produce: behind the
    // guard below this chip did nothing at all for a keyboard buyer, leaving
    // the signup up with no way to dismiss it.
    this.soleTrader.abandonPopupsForChipClick();
    if (this.soleTrader.mode === "business" || this.soleTrader.isDeciding()) return;
    this.soleTrader.setMode("business");
    this.openCompanySearchDropdown();
  }

  /**
   * Switch out of company search into manual entry. Deferred because the
   * sole-trader revert below can re-enter this file's own mode handling, and
   * doing that from inside the still-unwinding click event would reorder it
   * against the panel's own chip rebuild.
   */
  activateManualEntry() {
    // On the CLICK path, so Enter/Space take the popup down too (TWO-25503),
    // and before the guard below, which an outstanding signup makes refuse.
    this.soleTrader.abandonPopupsForChipClick();

    if (this.soleTrader.isDeciding()) return;

    // Captured synchronously: the deferred callback can't otherwise tell "was
    // already in sole-trader mode" from "switched into it during the defer".
    const leavingSoleTrader = this.soleTrader.mode === "sole_trader";

    setTimeout(() => {
      if (
        leavingSoleTrader &&
        this.soleTrader.mode === "sole_trader" &&
        !this.soleTrader.isDeciding()
      ) {
        this.soleTrader.setMode("business");
      }
      this.enterManualCompanyEntry();
    }, 0);
  }

  /** Repaint the chips and the query row against the current modes. */
  syncModeChips() {
    const panel = this.panel;
    if (panel) panel.syncChips();
  }

  // ------------------------------------------------------------ open / close

  /**
   * Open the panel and put the caret in its query field.
   *
   * @returns {boolean} whether there was a panel to open
   */
  openCompanySearchDropdown() {
    const panel = this.panel;
    if (!panel || !panel.isBound()) return false;
    panel.open();
    return true;
  }

  /**
   * Is the panel's own host on screen? Asked before opening from a control that
   * lives somewhere else: in tile placement the panel sits inside a payment box
   * WooCommerce collapses for every other method, so opening it there would
   * leave the buyer's click with no visible effect at all.
   *
   * @returns {boolean}
   */
  companySearchIsReachable() {
    return this.isOnScreen(jQuery(this.companyFieldSelector()));
  }

  /**
   * @param {object} [options] `returnFocus: false` where focus has already
   *        settled somewhere the buyer put it, so taking it back would undo
   *        their own move.
   */
  closeCompanySearchDropdown(options) {
    const panel = this.panel;
    if (panel) panel.close(options);
  }

  /** No production caller: the tests' read of the panel's open state. */
  companySearchDropdownIsOpen() {
    const panel = this.panel;
    return !!panel && panel.isOpen();
  }

  // -------------------------------------------------------------- selection

  /**
   * The buyer picked a company off the registry list.
   *
   * @param {Object} item the result row
   */
  onPick(item) {
    const instance = this.twoincInstance || Twoinc.getInstance();

    // The panel deliberately survives a sole-trader autofill flight or an open
    // signup popup, so a pick can land while `mode === "sole_trader"`. Refused
    // while still genuinely deciding, the same guard every other sole-trader
    // exit uses; once adopted, a pick is the buyer choosing a different
    // company.
    if (this.soleTrader.mode === "sole_trader") {
      if (this.soleTrader.isDeciding()) return;
      this.soleTrader.mode = "business";
      this.soleTrader.soleTraderAdopted = false;
      this.soleTrader.soleTraderReconfirmingCount = 0;
      this.soleTrader.updateChips();
      this.soleTrader.syncDifferentSoleTraderLink();
      this.syncSoleTraderSurfaces();
      this.soleTrader.leaveSoleTraderMode();
    }

    // The single write path (TWO-40): posted fields, instance record,
    // pairing tag and provenance in one call.
    twoincCompanyCapture.write(item.id, item.company_id, {
      country: this.currentCountry(),
      role: this.role
    });

    // A capture changes which company-name surface the buyer should be looking
    // at, and this is the primary path that creates one (TWO-25503).
    twoincDomHelper.toggleBusinessFields();

    this.renderCompanySummary(item.id, item.company_id);

    // Leave any loader alone: getApproval() below only arms a check.
    twoincDomHelper.clearIntentVerdicts();

    instance.getApproval();

    if (window.twoinc.enable_address_lookup === "yes") {
      instance.addressLookup(item, this.role);
    }
  }

  /**
   * Paint the company-name field with a name the plugin captured rather than
   * the buyer picked — a sole-trader adoption or a restore.
   *
   * @param {string} name
   */
  setDisplayName(name) {
    const panel = this.panel;
    if (panel && panel.isBound()) {
      panel.setDisplayText(name);
      return;
    }
    jQuery(this.companyFieldSelector()).val(twoincUtilHelper.blankToEmpty(name));
  }

  // -------------------------------------------------------------- sole trader

  /**
   * The element the sole-trader spinner paints over: the input box of whichever
   * company-NAME surface is currently visible. The box, not the field row, so
   * vertically centring doesn't float the spinner over the label too.
   */
  soleTraderSpinnerHost() {
    const $surface = this.companyNameSurface();
    if (!$surface.length) return $surface;
    const $wrap = $surface.find("." + this.fieldWrapClass).first();
    if ($wrap.length) return $wrap;
    return this.companyFieldAffordanceSlot();
  }

  /**
   * Show the sole-trader spinner for exactly as long as the flow is running.
   * Derived from state on every call, since mode and `flightDepth` move
   * independently and the host moves with the visible name surface.
   */
  syncSoleTraderSpinner() {
    jQuery("." + this.soleTraderSpinnerClass).remove();
    jQuery("." + this.soleTraderSpinnerHostClass).removeClass(this.soleTraderSpinnerHostClass);

    if (this.soleTrader.mode !== "sole_trader" || this.soleTrader.flightDepth === 0) return;

    const $host = this.soleTraderSpinnerHost();
    if ($host.length === 0) return;
    $host
      .addClass(this.soleTraderSpinnerHostClass)
      .append(
        '<span class="twoinc-search-spinner ' +
          this.soleTraderSpinnerClass +
          '" aria-hidden="true"></span>'
      );
  }

  /**
   * Everything the sole-trader flow's panel surfaces derive from `mode` and
   * `flightDepth`. One call site per state change so the chips and the spinner
   * cannot be re-synced by different callers and drift apart.
   */
  syncSoleTraderSurfaces() {
    this.syncModeChips();
    this.syncSoleTraderSpinner();
  }

  // ------------------------------------------------------------------ country

  /**
   * The country this control's address role currently holds, upper-cased, or ""
   * when absent/unset (TWO-24867). The single reader for every
   * country-sensitive path, so they cannot disagree on "the current country".
   */
  currentCountry() {
    return twoincAddressRoles.country(this.role);
  }

  /**
   * Whether a `change` on #billing_country is a REAL country change, as
   * opposed to WooCommerce re-emitting one during its own re-render
   * (TWO-25326). Records the new value as a side effect, so the caller must
   * invoke this exactly once per event and act on its answer.
   *
   * An empty reading is neither a change nor recorded: WooCommerce replaces
   * #billing_country wholesale on some re-renders, and a poll landing
   * mid-replacement would otherwise clear the captured company for nothing.
   * The first known country is not a change either — there is no previous
   * country to have moved away from.
   *
   * @param {string} country upper-cased ISO code currently in the field
   * @returns {boolean}
   */
  countryDidChange(country) {
    if (!country) {
      return false;
    }
    const previous = this.lastObservedCountry;
    this.lastObservedCountry = country;
    return !!previous && country !== previous;
  }

  /**
   * Whether this notification is the buyer emptying the country (TWO-27235),
   * and if so, drop the search in flight: it answers for the country just
   * left. Only the clear itself counts. The checkout re-notifies with the
   * country still empty (WooCommerce re-emits `change` on a re-render, every
   * `updated_checkout`, a Blocks store pass that moved another field), and
   * aborting on a repeat would drop the search the buyer has typed since.
   * The panel's abort also stops the spinner, since an aborted search never
   * settles to stop it. The captured company is kept: the same country
   * back leaves it valid, and another runs `countryDidChange()`'s path.
   * Invoke once per notification.
   *
   * @param {string} country upper-cased ISO code currently in the field
   * @returns {boolean}
   */
  countryDidClear(country) {
    if (country || this.countryCleared) {
      this.countryCleared = !country;
      return false;
    }
    this.countryCleared = true;
    if (this.panel) this.panel.abortActiveRequest();
    return true;
  }

  /**
   * Seed both trackers with the country the page settled on, without acting
   * on it. A page that loads with no country is already cleared, so its first
   * empty notification is a repeat, not a clear (TWO-27235).
   */
  seedCountry() {
    const country = this.currentCountry();
    this.countryDidChange(country);
    this.countryCleared = !country;
  }

  // ----------------------------------------------------------------- surfaces

  /**
   * Is this row actually on screen? The class test alone is not enough: a row
   * inside a collapsed payment tile carries no `hidden` class of its own, and
   * naming it as the visible surface strands the number label and the
   * sole-trader link inside something the buyer cannot see (TWO-25503).
   *
   * @param {Object} $el
   * @returns {boolean}
   */
  isOnScreen($el) {
    if (!$el || !$el.length) return false;
    let node = $el.get(0);
    while (node && node.nodeType === 1) {
      if (
        node.classList.contains("hidden") ||
        node.classList.contains(this.panelHiddenClass) ||
        node.hasAttribute("hidden")
      ) {
        return false;
      }
      // WooCommerce collapses a payment box by writing `display: none` inline,
      // which is what makes a relocated row unreachable without ever putting a
      // class on it.
      if (node.style && node.style.display === "none") return false;
      node = node.parentElement;
    }
    return true;
  }

  /** WooCommerce's own company row for this control's address role. */
  nativeCompanyRowSelector() {
    return twoincAddressRoles.field(this.role, "company") + "_field";
  }

  /**
   * The row that is the buyer's visible company-NAME surface right now.
   *
   * THE one place that decides it (TWO-25503). Every surface that has to sit
   * beside the company name — the read-only number label, the sole-trader link,
   * the in-flight spinner — asks here instead of re-deriving it.
   *
   * @returns {Object} jQuery
   */
  companyNameSurface() {
    const $native = jQuery(this.nativeCompanyRowSelector());

    const $search = this.isTileLocation()
      ? jQuery("#" + this.tileRowId)
      : jQuery(this.addressFieldSelector + "_field");
    if (this.isOnScreen($search)) return $search;
    if (this.isOnScreen($native)) return $native;

    return $native.length ? $native : $search;
  }

  /**
   * The slot a company-field affordance button hangs in, inside the native
   * company row.
   */
  companyFieldAffordanceSlot() {
    return this.affordanceSlotIn(
      jQuery(this.nativeCompanyRowSelector()),
      twoincAddressRoles.field(this.role, "company")
    );
  }

  /**
   * The affordance slot inside one company field row, self-healing when the
   * theme's markup lacks core's wrapper (TWO-25503).
   *
   * Falling back to the row itself would append the button as a sibling of both
   * the label and the input rather than right after the input, which is the
   * overlap-with-the-label bug this helper exists to avoid.
   *
   * @param {Object} $row the field row
   * @param {string} inputSelector the input the wrapper belongs around
   * @returns {Object} jQuery
   */
  affordanceSlotIn($row, inputSelector) {
    const $input = $row.find(inputSelector).first();
    if (!$input.length) {
      const $any = $row.find(".woocommerce-input-wrapper").first();
      return $any.length ? $any : $row;
    }

    // The panel is the input's own sibling inside this wrapper, so a link
    // appended here lands below both rather than between them.
    const $wrap = $input.closest("." + this.fieldWrapClass);
    if ($wrap.length) return $wrap;

    // The wrapper CONTAINING the input, never merely the row's first: a
    // fragment swap can leave a stale empty wrapper ahead of the live one.
    const $existing = $input.closest(".woocommerce-input-wrapper");
    if ($existing.length) return $existing;

    const $wrapper = jQuery('<span class="woocommerce-input-wrapper"></span>');
    $input.before($wrapper);
    $wrapper.append($input);
    return $wrapper;
  }

  // ---------------------------------------------------------------- placement

  /**
   * Render the company-search control into the payment tile, or leave it in the
   * address form, per `window.twoinc.company_search_location` (TWO-25326).
   *
   * REBUILT into the tile, never moved there: WooCommerce replaces the whole
   * `.woocommerce-checkout-payment` fragment on every payment-method, coupon,
   * shipping or quantity change, so a form row relocated into it is a row
   * WooCommerce can destroy with no warning.
   *
   * The tile input carries no `name` and holds no capture — it is painted from
   * the capture pair, since this fragment is replaced wholesale.
   */
  syncCompanySearchTileLocation() {
    const $slot = jQuery("." + this.companySearchTileSlotClass);

    if (!this.isTileLocation()) {
      $slot.addClass("hidden");
      // Ahead of the slot check: the slot lives in Two's gateway description,
      // so a checkout not offering Two has no other re-bind.
      this.rebindUnlessManual();
      return;
    }

    if (!$slot.length) return;

    let $row = $slot.find("#" + this.tileRowId);
    if (!$row.length) {
      $row = jQuery(
        '<div id="' +
          this.tileRowId +
          '" class="twoinc-inp-container form-row form-row-wide">' +
          '<label for="' +
          this.tileFieldSelector.replace("#", "") +
          '"></label>' +
          '<span class="woocommerce-input-wrapper">' +
          '<input type="text" id="' +
          this.tileFieldSelector.replace("#", "") +
          '" autocomplete="off">' +
          "</span>" +
          "</div>"
      );
      // Reuses the address row's own already-translated label rather than a
      // second string to keep in step with it.
      $row.find("label").text(this.companyNameLabelText());
      $slot.append($row);
    }

    const show =
      twoincCompanyCapture.modeFor(this.role) !== "manual" && this.companySearchIsOffered();
    $row.toggleClass("hidden", !show);
    $slot.toggleClass("hidden", !show);

    // Called even when the row is withdrawn — that is what unmounts a panel
    // the tile was carrying before the country moved.
    this.rebindUnlessManual();
  }

  /**
   * Re-bind the panel to whatever host is current, unless manual entry has
   * released the field.
   *
   * The re-bind is per instance and the host is per instance, so every path
   * that can have replaced a host — `updated_checkout`,
   * `toggleBusinessFields()` — runs this on each control rather than only the
   * one with a tile mount. WooCommerce replaces the shipping fields on the
   * same refreshes it replaces the payment fragment on, and `ensurePanel()`
   * registers no MutationObserver, so a control that is not re-bound here
   * stays a bare input.
   */
  rebindUnlessManual() {
    if (twoincCompanyCapture.modeFor(this.role) === "manual") return;
    this.attach();
  }

  /**
   * The company-name label, reusing the row WooCommerce renders rather than a
   * second string to keep in step with it. Core's optional/required markers go:
   * this field is neither posted nor validated.
   */
  companyNameLabelText() {
    const $label = jQuery("label[for='" + this.addressFieldSelector.replace("#", "") + "']")
      .first()
      .clone();
    $label.find(".optional, .required, abbr").remove();
    return twoincUtilHelper.blankToEmpty($label.text()).trim() || "Company name";
  }

  // ------------------------------------------------------------------ capture

  /**
   * The captured company name. The capture pair's own name field is the single
   * source: every capture path — registry pick, sole-trader adoption, manual
   * entry, user-meta restore, storage restore — writes it.
   */
  getCompanyName() {
    return twoincUtilHelper.blankToEmpty(twoincCompanyCapture.nameField(this.role).val());
  }

  /**
   * Throw away the captured company and everything derived from it.
   */
  clearSelectedCompany() {
    twoincDiagTemp.note("CLEAR " + this.role + " " + new Error().stack.split("\n").slice(2, 4).join(" < ").replace(/\s+/g, " ").slice(0, 160)); // [DIAG TEMP TWO-27630]
    this.setDisplayName("");
    this.attach();

    // Gated on PROVENANCE (TWO-40), not capture mode: in manual entry the
    // capture name field is the buyer's own typed input, and this runs on every
    // country change, so clearing unconditionally would wipe a name typed for
    // reasons of their own.
    const plugin_wrote_name = twoincCompanyCapture.isPluginWritten(
      twoincCompanyCapture.nameField(this.role)
    );
    twoincCompanyCapture.write(
      plugin_wrote_name ? "" : twoincCompanyCapture.nameField(this.role).val(),
      "",
      { role: this.role }
    );

    // This role's own address form, never the other's.
    // `clearAddress()`, not a blank `setAddress()` payload: the latter leaves
    // line 2 untouched by design (TWO-40), which would strand the
    // outgoing company's registry-written line 2 on the form.
    if (window.twoinc.enable_address_lookup === "yes") {
      Twoinc.getInstance().clearAddress(this.role);
    }
    // The registry phone goes with the address; a sole trader's verified
    // phone, which is not recorded as a registry phone, stays (TWO-27159).
    Twoinc.getInstance().retractRegistryPhone(this.role);
    Twoinc.getInstance().addressStateFor(this.role).registryApplied = false;
    // Not a blind `{}` (TWO-40): `write()` above already recomputed this, but
    // a shipping fallback may be the reason it isn't empty — clearing
    // billing's own capture doesn't mean nothing is captured any more.
    twoincCompanyCapture.syncOrderCompany();

    // Clearing a capture changes the visible company-name surface exactly as
    // creating one does (TWO-25503).
    twoincDomHelper.toggleBusinessFields();
    this.renderCompanySummary();
    twoincDomHelper.togglePaySubtitleDesc();

    // Guarded by the company-search counter: three seconds is long enough for
    // the buyer to change country again, or to pick a company, and this closure
    // would then overwrite `customerCompany` from whatever the DOM held at that
    // moment, undoing the newer capture.
    const seq = this.companySearchSeq;
    setTimeout(() => {
      if (seq !== this.companySearchSeq) return;
      // Resolver-based, so it is right to call from either role's clear: it
      // re-reads both roles' DOM and decides which (if either) the order
      // intent reads.
      twoincCompanyCapture.syncOrderCompany();
      this.renderCompanySummary();
    }, 3000);
  }

  // ------------------------------------------------------------------ summary

  /**
   * The read-only company-number label, built hidden on first use (TWO-25288;
   * scope narrowed TWO-25326).
   *
   * ONE <span> and no <input>: the captured number is a value the buyer is
   * shown, not a field they fill in.
   *
   * Re-anchored on every call, not just on creation: WooCommerce core's
   * `address-i18n.js` detaches and re-appends every `.form-row` in the billing
   * wrapper by priority on every checkout load, and this is a plain `<div>` that
   * never takes part in that resort. Guarded on `$node.prev()` so an
   * unconditional `insertAfter` doesn't collapse a text selection and restart
   * brand-overlay transitions when nothing drifted.
   */
  getCompanySummaryNode() {
    let $node = jQuery("#" + this.companySummaryId);
    const isNew = !$node.length;

    let $field = this.companyNameSurface();
    if (!$field.length)
      $field = jQuery(twoincCompanyCapture.numberFieldSelector(this.role) + "_field");
    if (!$field.length) $field = jQuery(this.nativeCompanyRowSelector());
    if (!$field.length) return $node;

    if (isNew) {
      $node = jQuery(
        '<div id="' +
          this.companySummaryId +
          '" class="twoinc-company-summary hidden">' +
          '<span class="twoinc-company-summary-id"></span>' +
          "</div>"
      );
    }

    const $wrapper = $field.closest(".twoinc-inp-container");
    const $anchor = $wrapper.length ? $wrapper : $field;
    if ($node.prev()[0] !== $anchor[0]) $node.insertAfter($anchor);
    return $node;
  }

  /**
   * Render the captured company's number, read-only (TWO-25288).
   *
   * Both arguments are optional. Callers that already hold the values pass them
   * (the pick handler, sole-trader autofill, the user-meta restore, which
   * writes #company_id after this runs); everyone else omits them and the
   * current inputs are read.
   */
  renderCompanySummary(companyName, companyId) {
    const data =
      companyName === undefined && companyId === undefined
        ? this.readCapturedCompany()
        : { company_name: companyName, organization_number: companyId };

    // Display-normalised (TWO-25326): an internally minted number reads
    // back as "" here, so a sole trader's captured company shows no number
    // label. The raw value stays on `#company_id`, which is what gets posted.
    const number = twoincUtilHelper.formatCompanyNumber(data.organization_number);

    const $node = this.getCompanySummaryNode();
    if (!$node.length) return;

    $node.find(".twoinc-company-summary-id").text(number);

    // Visible only in `search` mode (never `manual`, which clears #company_id;
    // never `sole_trader`, whose minted number isn't the buyer's own registry
    // identifier) with a non-synthetic number. Deliberately not gated on Two
    // being the selected method: the number belongs to the captured company,
    // not to Two's tile.
    const visible = Boolean(number && twoincCompanyCapture.modeFor(this.role) === "search");
    $node.toggleClass("hidden", !visible);
  }

  /**
   * Read the captured company straight out of the live inputs (TWO-25288) —
   * the capture pair's own fields, written by every capture mode.
   */
  readCapturedCompany() {
    return twoincCompanyCapture.sendablePair(this.role);
  }

  // ------------------------------------------------------------ manual entry

  /**
   * The link back out of manual entry and into company search, built hidden on
   * first use (TWO-25288). A real `<button type="button">` so it can't submit
   * the checkout form and so Enter/Space activate it natively.
   *
   * Bound directly on the element rather than delegated from document.body: a
   * delegated click handler was found live not to fire even though the mouse
   * event demonstrably reached this button.
   */
  getSearchCompanyBtnNode() {
    const id = this.searchCompanyBtnId;

    let $btn = jQuery("#" + id);
    if ($btn.length) return $btn;

    $btn = jQuery("<button></button>")
      .attr({ id: id, type: "button" })
      .text(this.searchCompanyText())
      .hide()
      .on("click", () => {
        this.exitManualCompanyEntry();
      })
      .on("keydown", (e) => {
        if (e.which !== 13 && e.which !== 32) return;
        e.preventDefault();
        e.stopPropagation();
        this.exitManualCompanyEntry();
      });

    this.companyFieldAffordanceSlot().append($btn);
    return $btn;
  }

  /**
   * Switch the company field from search to manual entry (TWO-25288). Reached
   * only from the manual-entry chip's activation, keyboard or mouse.
   */
  enterManualCompanyEntry() {
    // Guards the deferred activation landing AFTER an async sole-trader switch
    // raced in during the same tick: without it this would force the capture
    // mode back to `manual` and wipe the synthetic id that switch just wrote.
    if (this.soleTrader.mode === "sole_trader" || this.soleTrader.isDeciding()) return;
    // The chip stays on screen through the switch, so a fast second press
    // queues a second deferred call that would re-clear the field the buyer
    // has by then started typing into.
    if (twoincCompanyCapture.modeFor(this.role) === "manual") return;

    // The name the buyer was looking at, read before the mode switch below
    // repaints anything.
    const name = this.getCompanyName();

    twoincCompanyCapture.setModeFor(this.role, "manual");

    // The name stays, ready to edit, and so does the address; only the number
    // goes (TWO-26775). Through `write()`, the one writer of the number, so
    // the pairing tag, the instance record and the cart's remembered company
    // drop it too: a reload must never bring it back.
    jQuery(this.companyFieldSelector()).val(name);
    twoincCompanyCapture.write(name, "", { role: this.role });
    // Billing-first, shipping-fallback (TWO-40): manual entry on
    // EITHER role drops that role's own number, which can change what the
    // order intent resolves to regardless of which role owns it.
    twoincCompanyCapture.syncOrderCompany();

    if (this.panel) {
      this.panel.releaseField();
      // The panel's own return link renders beside the search field, which
      // manual entry hides; WooCommerce's own company field for this role is
      // where the buyer types, so the link belongs beside that instead.
      this.panel.removeBackToSearchLink();
    }

    this.getSearchCompanyBtnNode().show();

    twoincDomHelper.toggleBusinessFields();

    // Releasing the field leaves focus on nothing, so a keyboard or AT user
    // loses their place mid-checkout.
    this.focusVisibleCompanyField(twoincAddressRoles.field(this.role, "company"));

    Twoinc.getInstance().getApproval();
  }

  /**
   * Switch the company field back from manual entry to search (TWO-25288).
   */
  exitManualCompanyEntry() {
    twoincCompanyCapture.setModeFor(this.role, "search");

    twoincCompanyCapture.nameField(this.role).val("");
    twoincCompanyCapture.numberField(this.role).val("");
    // Billing-first, shipping-fallback (TWO-40) — see
    // `enterManualCompanyEntry`'s own comment.
    twoincCompanyCapture.syncOrderCompany();

    this.getSearchCompanyBtnNode().hide();
    twoincDomHelper.toggleBusinessFields();

    // After toggleBusinessFields deliberately: the panel anchors against a
    // field that is only laid out once shown.
    Twoinc.getInstance().enableCompanySearch();

    if (!this.openCompanySearchDropdown()) {
      this.focusVisibleCompanyField(this.companyFieldSelector());
    }

    Twoinc.getInstance().getApproval();
  }

  /**
   * Move focus to a company field, if it is actually focusable (TWO-25288).
   * Guarded rather than a bare `.focus()`: the target may be absent on a
   * surface that renders no company field, and `.focus()` on an empty set is a
   * silent no-op that reads as success.
   */
  focusVisibleCompanyField(selector) {
    const $field = jQuery(selector);
    if (!$field.length || $field.prop("disabled")) return false;
    $field.trigger("focus");
    return jQuery(document.activeElement).is($field);
  }
}

/**
 * The PRIMARY (billing/invoice) `TwoCompanySearch` instance. Owns the payment
 * tile relocation and every invoice-scoped extra (address lookup, sole-trader
 * user-meta restore, required-field cues) — see `twoincSelectWooHelperShipping`
 * below for the delivery/shipping role's own instance.
 */
let twoincSelectWooHelper = new TwoCompanySearch({
  addressFieldSelector: "#billing_company_display",
  tileFieldSelector: "#twoinc_tile_company_name"
});

/**
 * The SECOND `TwoCompanySearch` instance, on the delivery/shipping role
 * (TWO-40): billing's own second-address-panel counterpart,
 * same class, own DOM ids/classes so it owns its own nodes rather than
 * reusing the billing instance's. No `tileFieldSelector` — shipping company
 * capture has no payment-tile relocation concept, the search control's only
 * mount is the shipping address panel itself.
 */
let twoincSelectWooHelperShipping = new TwoCompanySearch({
  role: twoincAddressRoles.delivery(),
  addressFieldSelector: "#shipping_company_display",
  searchCompanyBtnId: "search_shipping_company_btn",
  companySummaryId: "twoinc_shipping_company_summary",
  differentSoleTraderBtnId: "select_different_sole_trader_btn_shipping",
  soleTraderNoteSlotClass: "twoinc-sole-trader-note-slot-shipping",
  soleTraderSpinnerClass: "twoinc-sole-trader-spinner-shipping",
  soleTraderSpinnerHostClass: "twoinc-name-searching-shipping"
});

/** A launch of either role is blurring the focus holder (TWO-25658) — not the buyer leaving the field. */
function twoincSoleTraderLaunching() {
  return (
    twoincSelectWooHelper.soleTrader.openingSignup ||
    twoincSelectWooHelperShipping.soleTrader.openingSignup
  );
}

/**
 * Every mounted company-search control, for the flows that must treat the two
 * symmetrically (bootstrap binding, per-refresh re-binding). A list rather
 * than two named calls so a third role cannot be added without those flows
 * picking it up.
 */
let twoincCompanySearchControls = [twoincSelectWooHelper, twoincSelectWooHelperShipping];

/**
 * The buyer countries the merchant record allows, mirroring
 * `WC_Twoinc::is_buyer_country_supported()`. Absent is no allowlist
 * and restricts nothing; an empty list is a restriction nothing satisfies.
 */
let twoincSupportedBuyerCountries = {
  isSupported: function (country) {
    const allowlist = window.twoinc && window.twoinc.supported_buyer_countries;
    if (!Array.isArray(allowlist)) return true;
    return !!country && allowlist.indexOf(country.toUpperCase()) !== -1;
  }
};

/**
 * The ISO country codes the company registry search covers, from Two's API —
 * the ordinary company-search control's own gate, parallel to
 * `twoincSoleTrader.availabilityByCountry` but a single global list rather
 * than a per-country lookup: one response carries every supported country at
 * once, so one fetch for the page's lifetime covers every role.
 */
let twoincSupportedSearchCountries = {
  /** @type {string[]|null} null until the first fetch resolves. */
  countries: null,

  /** @type {Object|null} the jqXHR of a fetch in flight, so a caller mid-fetch does not start a second one. */
  fetchPromise: null,

  /** Idempotent: every caller that might need the answer calls this rather than coordinating who fetches first. */
  ensureFetched: function () {
    if (this.countries !== null || this.fetchPromise) return;
    const cfg = (window.twoinc && window.twoinc.api_proxy) || {};
    if (!cfg.supported_countries_url) return;
    const self = this;
    this.fetchPromise = jQuery
      .get(cfg.supported_countries_url, { csrf_token: cfg.csrf_token })
      .done(function (response) {
        if (response && Array.isArray(response.supported_countries)) {
          self.countries = response.supported_countries;
        }
      })
      // Fail-soft: a network blip or a 429 on THIS call leaves `countries`
      // null, which `isSupported()` reads as "everything supported" — a
      // transient failure here must never hide the search control.
      .always(function () {
        self.fetchPromise = null;
        // On `document`, where the listener is: this file evaluates in the HEAD,
        // so a body-rooted pair can be reached before `document.body` exists.
        jQuery(document).trigger("twoinc_supported_search_countries_updated");
      });
  },

  /**
   * Fail-open: no answer yet, or an empty/absent country, reads as supported.
   *
   * @param {string} country
   * @returns {boolean}
   */
  isSupported: function (country) {
    if (!Array.isArray(this.countries) || !country) return true;
    return this.countries.indexOf(country.toUpperCase()) !== -1;
  }
};

// The fetch above resolves after every control may already have attached
// (or not yet have), so each control re-checks itself once the answer lands
// rather than the fetch trying to know who asked.
//
// Rooted on `document`: this file is enqueued into the HEAD, where
// `document.body` is still null and a binding on it reaches nothing.
// Namespaced and unbound first so a second evaluation of this script replaces
// the handler rather than stacking a second one bound to the first
// evaluation's controls.
jQuery(document)
  .off("twoinc_supported_search_countries_updated.twoincSupportedCountries")
  .on("twoinc_supported_search_countries_updated.twoincSupportedCountries", function () {
    twoincCompanySearchControls.forEach(function (control) {
      control.syncCompanySearchAvailability();
    });
  });

// Back-compat alias: every flow that predates the shipping instance and is
// genuinely invoice-scoped by design (order-intent, order restore from user
// meta, the billing-country change handler) keeps addressing the billing
// controller under this name rather than threading `twoincSelectWooHelper`
// through every one of those call sites.
let twoincSoleTrader = twoincSelectWooHelper.soleTrader;

let twoincDomHelper = {
  /** Add a placeholder after an input, used for moving fields in the DOM. */
  addPlaceholder: function ($el, name) {
    let $placeholder = jQuery("#twoinc-" + name + "-source");
    if ($placeholder.length > 0) return;
    $placeholder = jQuery('<div id="twoinc-' + name + '-source" class="twoinc-source"></div>');
    $placeholder.insertAfter($el);
  },
  /** Move a field to Twoinc template location and leave a placeholder. */
  moveField: function (selector, name) {
    const $el = jQuery("#" + selector);
    twoincDomHelper.addPlaceholder($el, name);
    const $target = jQuery("#twoinc-" + name + "-target");
    $el.insertAfter($target);
  },
  /** Move a field back to its original location. */
  revertField: function (selector, name) {
    const $el = jQuery("#" + selector);
    const $source = jQuery("#twoinc-" + name + "-source");
    if ($source.length > 0) {
      $el.insertAfter($source);
    }
  },
  /**
   * Move the fields to their original or Twoinc template location.
   *
   * Phone and email used to be pulled up here too (into the pre-billing
   * "representative" wrapper, alongside first/last name), so a buyer would
   * see one field order on first paint and a different one ~1s later once
   * this fired. That grouping's own visual cue (an h3 heading) was commented
   * out back in 2021 and never replaced with CSS, so nothing distinguishes
   * the wrapper today — it was pure reorder with no remaining display
   * purpose. Phone/email now stay in their native WC position.
   */
  positionFields: function () {
    setTimeout(function () {
      // If business account
      if (twoincDomHelper.isTwoincSelected()) {
        twoincDomHelper.moveField("billing_first_name_field", "fn");
        twoincDomHelper.moveField("billing_last_name_field", "ln");
      } else {
        twoincDomHelper.revertField("billing_first_name_field", "fn");
        twoincDomHelper.revertField("billing_last_name_field", "ln");
      }

      twoincDomHelper.toggleTooltip(
        '#billing_phone, label[for="billing_phone"]',
        window.twoinc.text.tooltip_phone
      );
      twoincDomHelper.toggleTooltip(
        '#billing_company_display, label[for="billing_company_display"], #billing_company, label[for="billing_company"]',
        window.twoinc.text.tooltip_company
      );
    }, 100);
  },
  /**
   * Mark checkout inputs invalid
   */
  markFieldInvalid: function (fieldWrapperId) {
    const fieldWrapper = document.querySelector("#" + fieldWrapperId);

    if (fieldWrapper && fieldWrapper.classList) {
      fieldWrapper.classList.remove("woocommerce-validated");
      fieldWrapper.classList.add("woocommerce-invalid");
    }
  },
  /**
   * Toggle the visual cues for required fields
   */
  toggleRequiredCues: function ($targets, is_required) {
    // For each input
    $targets.find(":input").each(function () {
      // Get the input
      const $input = jQuery(this);

      // Get the input row
      const $row = $input.parents(".form-row");

      // Toggle the required property
      if (is_required) {
        $input.attr("required", true);

        // Add 'required' visual cue
        if ($row.find("label .twoinc-required, label .required").length == 0) {
          $row
            .find("label")
            .append('<abbr class="required twoinc-required" title="required">*</abbr>');
        }
        $row.find("label .optional").hide();
      } else {
        $input.attr("required", false);

        // Show the hidden optional visual cue
        $row.find("label .twoinc-required").remove();
        $row.find("label .optional").show();
      }
    });
  },
  /**
   * Toggle the custom business fields for Twoinc
   */
  toggleBusinessFields: function () {
    // Get the targets
    let allTargets = [
      ".woocommerce-company-fields",
      ".woocommerce-representative-fields",
      "#billing_phone_field",
      "#billing_company_display_field",
      "#billing_company_field",
      "#company_name_field",
      "#company_id_field",
      "#invoice_email_field",
      "#purchase_order_number_field",
      "#project_field",
      "#department_field"
    ];
    let visibleTargets = [
      ".woocommerce-company-fields",
      ".woocommerce-representative-fields",
      "#billing_phone_field"
    ];
    let requiredTargets = [];

    // Toggle the targets based on the account type
    const isTwoincSelected =
      twoincDomHelper.isTwoincVisible() && twoincDomHelper.isTwoincSelected();

    // The company NAME is always on screen, as exactly one of two elements —
    // this search control or WooCommerce's native `#billing_company`. Never
    // neither: a buyer with nowhere to see or enter the company name is the
    // regression this replaces (an unsupported country hid the search control
    // and left a bare "Company ID" box behind, with no name capture
    // anywhere). Never both in the same place either — the one
    // exception is `company_search_location === "payment_tile"` below, where
    // the two are not competing for the same position: the search control has
    // been relocated into the payment tile, so the native field is what the
    // address area still needs (live-verified).
    //
    // The search control is the visible surface for BOTH capture modes that
    // render a name into it — an ordinary registry pick and an adopted sole
    // trader (TWO-40: `lockCapturedFields()` seeds the widget
    // with the adopted company as its own selection, the same way PrestaShop's
    // `adoptSoleTraderBuyer()` never swaps its own search field away). Only
    // manual entry takes it away, handing the name over to the native field,
    // and is reachable only via `enterManualCompanyEntry` — never as a side
    // effect of Two being unavailable or of the merchant's admin setting:
    // WHERE the control renders is `company_search_location`'s business,
    // below, never whether it's active.
    //
    // The country takes it away only where no mode is left for it:
    // the name-only layout, capture mode still "search". A country the lookup
    // merely returns nothing for still reports that through the dropdown.
    const showCompanySearch =
      twoincCompanyCapture.mode !== "manual" && twoincSelectWooHelper.companySearchIsOffered();

    // The capture pair's own rows are hidden but posted; in tile placement the
    // stock address row stays, whatever the tile shows.
    if (showCompanySearch && !twoincSelectWooHelper.isTileLocation()) {
      visibleTargets.push("#billing_company_display_field");
    } else {
      visibleTargets.push("#billing_company_field");
    }

    // The shipping company row, same shown-for-every-country rule as billing's
    // above, minus the tile relocation (shipping has no tile mount — TWO-40).
    // Independent capture mode: the buyer can be in manual entry on one
    // address and search on the other.
    // Gated on the shipping form actually existing at all (no country field
    // means a virtual/no-shipping cart), so this is a no-op on a checkout that
    // never renders a shipping address in the first place.
    const hasShippingAddress =
      jQuery(twoincAddressRoles.field(twoincAddressRoles.delivery(), "country")).length > 0;
    if (hasShippingAddress) {
      allTargets.push("#shipping_company_display_field", "#shipping_company_field");
      if (
        twoincCompanyCapture.modeFor(twoincAddressRoles.delivery()) !== "manual" &&
        twoincSelectWooHelperShipping.companySearchIsOffered()
      ) {
        visibleTargets.push("#shipping_company_display_field");
      } else {
        visibleTargets.push("#shipping_company_field");
      }
    }

    if (isTwoincSelected) {
      visibleTargets.push(
        "#invoice_email_field",
        "#purchase_order_number_field",
        "#project_field",
        "#department_field"
      );
      requiredTargets.push("#billing_phone_field");
    }

    allTargets = jQuery(allTargets.join(","));
    requiredTargets = jQuery(requiredTargets.join(","));
    visibleTargets = jQuery(visibleTargets.join(","));

    allTargets.addClass("hidden");
    visibleTargets.removeClass("hidden");

    // Toggle the required fields based on the account type
    twoincDomHelper.toggleRequiredCues(allTargets, false);
    twoincDomHelper.toggleRequiredCues(requiredTargets, isTwoincSelected);

    twoincDomHelper.syncCompanyFieldWrappers();

    // Relocate the company-search control (TWO-25326) before
    // renderCompanySummary() below: the summary's anchor is relative to
    // whichever field is currently its neighbour, and this call may just have
    // moved that field's wrapper into the tile.
    twoincSelectWooHelper.syncCompanySearchTileLocation();

    twoincSelectWooHelper.renderCompanySummary();

    // After it: the "select a different sole trader" link anchors against
    // whichever company-NAME field this function just decided to show.
    twoincSelectWooHelper.soleTrader.syncDifferentSoleTraderLink();

    twoincDomHelper.syncCompanyAffordanceSpacing();

    if (hasShippingAddress) {
      // Before renderCompanySummary() for the same reason billing's re-bind is
      // (above): the summary anchors against the field this control mounts on.
      twoincSelectWooHelperShipping.rebindUnlessManual();
      twoincSelectWooHelperShipping.renderCompanySummary();
      twoincSelectWooHelperShipping.soleTrader.syncDifferentSoleTraderLink();
    }
  },
  /**
   * Mirror each company field's visibility onto its enclosing wrapper
   * (TWO-25288). The payment tile lays its company row out in a
   * `.twoinc-inp-container` with its own hidden state, which the function
   * above doesn't touch — a no-op wherever there is no such wrapper.
   */
  syncCompanyFieldWrappers: function () {
    jQuery(
      "#billing_company_display_field, #billing_company_field, #company_name_field, #company_id_field"
    ).each(function () {
      const $field = jQuery(this);
      const $wrapper = $field.closest(".twoinc-inp-container");
      if (!$wrapper.length) return;
      $wrapper.toggleClass("hidden", $field.hasClass("hidden"));
    });
  },
  /**
   * Runs after every show/hide of either affordance link. Marked per
   * row, not from "is either link visible": in payment-tile placement the
   * sole-trader link hangs in the tile row, and marking the address rows from
   * that closes the visible one's bottom margin under nothing.
   */
  syncCompanyAffordanceSpacing: function () {
    const rows = "#billing_company_field, #billing_company_display_field";
    const $hosts = jQuery(["#search_company_btn", "#select_different_sole_trader_btn"].join(","))
      .filter(function () {
        return jQuery(this).css("display") !== "none";
      })
      .closest(rows);
    jQuery(rows).each(function () {
      jQuery(this).toggleClass("twoinc-affordance-shown", $hosts.index(this) >= 0);
    });
  },
  deselectPaymentMethod: function () {
    const paymentMethodRadioObj = jQuery(':input[value="' + window.twoinc.gateway_id + '"]');
    if (paymentMethodRadioObj) {
      paymentMethodRadioObj.prop("checked", false);
    }
  },
  /**
   * Whether the latest verdict lets the buyer pay with Two. The Blocks tile
   * reads it at payment setup (TWO-26292): there the radio is Blocks' own, and
   * neither unticking nor disabling it changes the method Blocks submits.
   */
  paymentMethodSelectable: true,
  /** TWO-25657: unticking alone let the buyer re-tick and submit a declined order. */
  setPaymentMethodSelectable: function (selectable) {
    twoincDomHelper.paymentMethodSelectable = selectable;
    jQuery(':input[value="' + window.twoinc.gateway_id + '"]').prop("disabled", !selectable);
  },
  toggleTooltip: function (selectorStr, tooltip) {
    if (window.twoinc.display_tooltips !== "yes") return;

    jQuery(selectorStr).each(function () {
      if (twoincDomHelper.isTwoincSelected()) {
        if (!jQuery(this).attr("original-title") && tooltip !== jQuery(this).attr("title")) {
          jQuery(this).attr("original-title", jQuery(this).attr("title"));
        }
        jQuery(this).attr("title", tooltip);
      } else {
        jQuery(this).attr("title", jQuery(this).attr("original-title"));
        jQuery(this).attr("original-title", "");
      }
    });
  },
  /**
   * The captured company as the intent-message sentences want it
   * (TWO-25326): "<name> (<number>)", or bare <name> when there's no
   * number. Never "<name> ()" — an absent number is genuinely absent.
   */
  getCompanyLabelText: function (name, number) {
    // TWO-25326: bracket composition and synthetic-number suppression
    // both live in twoincUtilHelper — the search dropdown needs the same
    // rule with a different escaping contract, and the two must not drift.
    return twoincUtilHelper.formatCompanyLabel(name, number);
  },
  /**
   * Write a verdict box's sentence, only when it isn't already that
   * sentence: `.text()` mutates the child text node unconditionally, which
   * inside a `role="status"`/`role="alert"` region re-announces the same
   * verdict to assistive tech on every unrelated re-render.
   */
  setPayBoxText: function ($box, text) {
    // Per element, not per set: `.text()` on a multi-element set returns
    // the concatenation of all of them, so comparing the whole set can miss
    // a case where one copy already matches and another doesn't. Walking
    // element-wise gets every copy right without over-mutating any of them
    // — reachable if a fragment swap ever leaves two copies of the gateway
    // description live.
    $box.each(function () {
      const $one = jQuery(this);
      if ($one.text() === text) return;
      $one.text(text);
    });
  },
  /**
   * The company label a verdict should name: the snapshot taken when the
   * request was issued, or a live DOM read when there's none. Snapshotting
   * fixes a wrong-company verdict: these sentences re-read the DOM at paint
   * time, but supersession only starts when the next request is issued, so
   * a response for company A landing in that gap could paint A's verdict
   * with B's name in it.
   *
   * The live read stays as the fallback for callers re-rendering rather
   * than reporting a response (`updateElements()`, picker handlers), where
   * the DOM is the current truth.
   */
  resolveCompanyLabel: function (snapshot) {
    // Empty snapshot honoured deliberately (`typeof`, not truthiness): ""
    // means the capture read blank when the request went out. Falling back
    // to a live read here was tried and reverted — by paint time the buyer
    // may have moved to another company, reintroducing the wrong-company
    // defect the snapshot exists to prevent.
    if (typeof snapshot === "string") return snapshot;
    return twoincDomHelper.readCompanyLabelFromDom();
  },
  /**
   * `<name> (<number>)` from the order-intent record — the same
   * `customerCompany` the request body is built from, so a verdict's
   * sentence and the question it answers can never name different
   * companies.
   */
  readCompanyLabelFromRecord: function () {
    const record = Twoinc.getInstance().customerCompany || {};
    return twoincDomHelper.getCompanyLabelText(
      twoincUtilHelper.blankToEmpty(record.company_name),
      twoincUtilHelper.blankToEmpty(record.organization_number)
    );
  },
  readCompanyLabelFromDom: function () {
    const captured = twoincSelectWooHelper.readCapturedCompany();
    return twoincDomHelper.getCompanyLabelText(
      twoincUtilHelper.blankToEmpty(captured.company_name),
      twoincUtilHelper.blankToEmpty(captured.organization_number)
    );
  },
  /**
   * Take any previous order-intent verdict off screen, and nothing else
   * (TWO-25326). The loading state is deliberately left alone: a request
   * from an earlier check may still be in flight with the loader up for
   * it, and blanket-hiding would blink the spinner off until the new
   * request is actually issued.
   */
  clearIntentVerdicts: function () {
    // "Every pay-box except the loading state", rather than a list of the
    // verdict classes, so a brand overlay or later ticket adding a fourth
    // verdict box is still covered. The company-required notice is excluded
    // too: it states what the form holds, not how some past request was
    // answered, so nothing about a new request retires it.
    jQuery(".twoinc-pay-box").not(".twoinc-loader, .twoinc-err-no-company").addClass("hidden");
    twoincDomHelper.setPaymentMethodSelectable(true);
  },
  /**
   * Take the term chips off screen while Two cannot be paid with at all.
   *
   * Its own class rather than the `hidden` one `twoincTermChips.refresh()`
   * owns: the two conditions are independent, and sharing a class would let
   * either one un-hide what the other is hiding.
   */
  setTermChipsWithheld: function (withheld) {
    jQuery(".twoinc-term-chips, .twoinc-term-chips-heading").toggleClass(
      "twoinc-withheld",
      withheld
    );
  },
  /**
   * Retire the company-required state — its notice and the chip withholding
   * that goes with it.
   *
   * `getApproval()` is the only caller, and the only route in is its own
   * no-company branch: nothing else paints this state, and nothing else may
   * take it down while the form still cannot pay.
   */
  clearCompanyRequiredNotice: function () {
    jQuery(".twoinc-pay-box.twoinc-err-no-company").addClass("hidden");
    twoincDomHelper.setTermChipsWithheld(false);
  },
  /**
   * Bumped by every pay-box paint. A deferred retire captures it at paint time
   * and compares before hiding, so it retires only its own notice — the box
   * being visible is not proof it is still the one that was painted, since a
   * later path can repaint the SAME box with a longer-lived message.
   */
  payBoxPaintSeq: 0,
  togglePaySubtitleDesc: function (action, errSelector, companyLabel) {
    twoincDomHelper.payBoxPaintSeq += 1;
    // Read before the blanket hide below, which erases the distinction: only a
    // NEW company-required state re-announces (see the `no-company` branch).
    const noCompanyWasShown = !jQuery(".twoinc-pay-box.twoinc-err-no-company").hasClass("hidden");
    jQuery(".twoinc-pay-box").addClass("hidden");
    // A term the buyer cannot be quoted on is not an offer.
    twoincDomHelper.setTermChipsWithheld(action === "no-company");
    // TWO-25657: `.twoinc-busy-retry` is the shop's own limiter, not a verdict.
    twoincDomHelper.setPaymentMethodSelectable(
      !(action === "errored" && errSelector !== ".twoinc-busy-retry")
    );
    if (["checking-intent", "intent-approved", "errored", "no-company"].includes(action)) {
      if (action === "no-company") {
        let $noCompany = jQuery(".twoinc-pay-box.twoinc-err-no-company");
        if ($noCompany.data("twoincDefaultText") === undefined) {
          $noCompany.data("twoincDefaultText", $noCompany.text());
        }
        // Emptied while still hidden, then filled once revealed, so the live
        // region sees a real content change. A repeat paint skips the empty and
        // `setPayBoxText` finds the text unchanged, so nothing re-announces.
        if (!noCompanyWasShown) $noCompany.empty();
        $noCompany.removeClass("hidden");
        twoincDomHelper.setPayBoxText($noCompany, $noCompany.data("twoincDefaultText"));
      } else if (action === "checking-intent") {
        // Suppressed by the brand => the loader div is absent, so this is a
        // no-op on an empty jQuery set.
        jQuery(".twoinc-pay-box.twoinc-loader").removeClass("hidden");
      } else if (action === "intent-approved") {
        // The notice ships the no-company sentence as its text and the
        // company variant as a template on data-company-template. Substitute
        // always from the template, so a later company change re-renders and
        // an emptied company falls back to the served sentence. TWO-25326: the
        // token stands for the whole "<name> (<number>)" chunk.
        let intentBox = jQuery(".twoinc-pay-box.twoinc-intent-approved");
        if (intentBox.data("twoincDefaultText") === undefined) {
          intentBox.data("twoincDefaultText", intentBox.text());
        }
        // Unhidden before its text is written, not after: role="status"/
        // role="alert" only announce a content change made while the region
        // is in the accessibility tree, and this function hides every
        // pay-box first — writing then revealing would mutate a region not
        // yet in the tree, then reveal one with no change to announce.
        intentBox.removeClass("hidden");
        let companyTemplate = intentBox.attr("data-company-template");
        let companyText = twoincDomHelper.resolveCompanyLabel(companyLabel);
        if (companyTemplate && companyText) {
          twoincDomHelper.setPayBoxText(
            intentBox,
            companyTemplate.replace("{company}", function () {
              // Function replacer: a string replacer honours special
              // patterns like `$&`/`$$` inside the SECOND argument, so a
              // company literally named "Acme $& Corp" or "50% Ltd $$"
              // would come out mangled with a plain-string replace. A
              // function replacer passes companyText through literally,
              // no matter what it contains.
              return companyText;
            })
          );
        } else {
          twoincDomHelper.setPayBoxText(intentBox, intentBox.data("twoincDefaultText"));
        }
      } else if (action === "errored") {
        // TWO-25326: the "not available" box carries the same
        // data-company-template/token mechanism as the approved notice
        // above, but ONLY on `.twoinc-err-payment-default` — the phone-number
        // box is a fixed, unrelated message and never gets one.
        let $errBox = jQuery(".twoinc-pay-box" + errSelector);
        // Unhidden first, for the announcement reason given in the approved
        // branch above. The phone-number box has no text to rewrite, so for
        // it this is simply the reveal.
        $errBox.removeClass("hidden");
        if (errSelector === ".twoinc-err-payment-default") {
          if ($errBox.data("twoincDefaultText") === undefined) {
            $errBox.data("twoincDefaultText", $errBox.text());
          }
          let declinedTemplate = $errBox.attr("data-company-template");
          let companyText = twoincDomHelper.resolveCompanyLabel(companyLabel);
          if (declinedTemplate && companyText) {
            twoincDomHelper.setPayBoxText(
              $errBox,
              declinedTemplate.replace("{company}", function () {
                return companyText;
              })
            );
          } else {
            twoincDomHelper.setPayBoxText($errBox, $errBox.data("twoincDefaultText"));
          }
        }
      }
    }
  },
  /**
   * Get company data from current HTML inputs
   */
  getCompanyData: function () {
    return {
      company_name: twoincSelectWooHelper.getCompanyName(),
      // Through the one country resolver (TWO-40). Read raw here, this
      // deferred re-read un-cased a `country_prefix` the picker had pinned
      // upper-cased, so the same capture had two spellings depending on which
      // writer got there last.
      country_prefix: twoincSelectWooHelper.currentCountry(),
      organization_number: jQuery("#company_id").val()
    };
  },
  /**
   * Get representative data from current HTML inputs
   */
  getRepresentativeData: function () {
    let representativeData = {};
    if (jQuery("#billing_email").val())
      representativeData["email"] = jQuery("#billing_email").val();
    if (jQuery("#billing_phone").val())
      representativeData["phone_number"] = jQuery("#billing_phone").val();
    representativeData["first_name"] = jQuery("#billing_first_name").val();
    representativeData["last_name"] = jQuery("#billing_last_name").val();
    return representativeData;
  },
  /**
   * Check if twoinc payment is currently selected
   */
  isTwoincSelected: function () {
    return jQuery('input[name="payment_method"]:checked').val() === window.twoinc.gateway_id;
  },
  /**
   * Check if twoinc payment is currently visible
   */
  isTwoincVisible: function () {
    return (
      jQuery("li.wc_payment_method.payment_method_" + window.twoinc.gateway_id).css("display") !==
      "none"
    );
    //return jQuery('#payment_method_' + window.twoinc.gateway_id + ':visible').length !== 0
  },
  getPriceRecursively: function (node) {
    if (!node) return;
    if (node.classList && node.classList.contains("woocommerce-Price-currencySymbol")) return;
    if (node.childNodes) {
      for (let n of node.childNodes) {
        let val = twoincDomHelper.getPriceRecursively(n);
        if (val) {
          return val;
        }
      }
    }
    if (node.nodeName === "#text") {
      let val = node.textContent
        .replaceAll(window.twoinc.price_thousand_separator, "")
        .replaceAll(window.twoinc.price_decimal_separator, ".");
      if (!isNaN(val) && !isNaN(parseFloat(val))) {
        return parseFloat(val);
      }
    }
  },
  getPrice: function (priceName) {
    let node =
      document.querySelector("." + priceName + " .woocommerce-Price-amount bdi") ||
      document.querySelector("." + priceName + " .woocommerce-Price-amount");
    return twoincDomHelper.getPriceRecursively(node);
  },
  saveCheckoutInputs: function () {
    let checkoutInputs = [];
    let checkoutForm = document.querySelector('form[name="checkout"]');
    // The Blocks skin's hidden storage host, which is a div and not a form.
    if (!checkoutForm)
      checkoutForm = document.querySelector("div.checkout.woocommerce-checkout.custom-checkout");
    // still not found
    if (!checkoutForm) return;

    for (let inp of checkoutForm.querySelectorAll('input:not([type="radio"],[type="checkbox"])')) {
      if (inp.getAttribute("id")) {
        checkoutInputs.push({
          htmlTag: inp.tagName,
          id: inp.getAttribute("id"),
          name: inp.getAttribute("name"),
          type: inp.getAttribute("type"),
          val: inp.value
        });
      }
    }
    for (let inp of checkoutForm.querySelectorAll(
      'input[type="radio"]:checked,input[type="checkbox"]:checked'
    )) {
      if (inp.getAttribute("id")) {
        checkoutInputs.push({
          htmlTag: inp.tagName,
          id: inp.getAttribute("id"),
          name: inp.getAttribute("name"),
          type: inp.getAttribute("type")
        });
      }
    }
    for (let inp of checkoutForm.querySelectorAll('span[id$="-container"]')) {
      if (inp.getAttribute("id")) {
        let textOnly = inp.textContent;
        let hasPlaceholder = false;
        let subs = [];
        inp.childNodes.forEach(function (val) {
          if (val.nodeType === Node.TEXT_NODE) {
            textOnly = val.nodeValue.trim();
          } else if (val.nodeType === Node.ELEMENT_NODE) {
            if (val.classList.contains("select2-selection__placeholder")) {
              // A picker's empty-field hint is an element child, so without
              // this it would be snapshotted as though the buyer had chosen an
              // option of that name. Excluded from `subs` too, or
              // loadStorageInputs() would render it twice.
              hasPlaceholder = true;
              return;
            }
            subs.push(val.outerHTML);
          }
        });
        if (hasPlaceholder) textOnly = "";
        checkoutInputs.push({
          htmlTag: inp.tagName,
          id: inp.getAttribute("id"),
          parentLabel: inp.parentNode.getAttribute("aria-labelledby"),
          html: inp.outerHTML,
          type: "select",
          name: inp.getAttribute("id"),
          val: textOnly,
          subs: subs
        });
      }
    }
    for (let inp of checkoutForm.querySelectorAll("select")) {
      if (inp.getAttribute("id")) {
        if (inp.querySelector('option[value="' + inp.value + '"]')) {
          checkoutInputs.push({
            htmlTag: inp.tagName,
            id: inp.getAttribute("id"),
            val: inp.value,
            optionHtml: inp.querySelector('option[value="' + inp.value + '"]').outerHTML
          });
        }
      }
    }
    // The company is the one field this snapshot may not carry: it outlives
    // the cart the capture was made in, and the server holds it instead.
    const captured = twoincCompanyCapture.capturedFieldIds();
    sessionStorage.setItem(
      "checkoutInputs",
      JSON.stringify(
        checkoutInputs.filter(function (inp) {
          return captured.indexOf(inp.id) < 0;
        })
      )
    );
    // Alongside the field snapshot, since the same restore consumes both.
    twoincCompanyCapture.rememberCaptureMode();
  },
  /** The one read path for the snapshot. */
  storedCheckoutInputs: function () {
    const raw = sessionStorage.getItem("checkoutInputs");
    if (!raw) return null;
    try {
      return JSON.parse(raw);
    } catch (e) {
      return null;
    }
  },
  getCheckoutInput: function (htmlTag, inpType, inpName) {
    let checkoutInputs = twoincDomHelper.storedCheckoutInputs();
    if (!checkoutInputs) return;
    for (let inp of checkoutInputs) {
      if (inp.htmlTag === htmlTag && inp.type === inpType && inp.name === inpName) {
        return inp;
      }
    }
  },
  loadStorageInputs: function () {
    let checkoutInputs = twoincDomHelper.storedCheckoutInputs();
    if (!checkoutInputs) return;
    const captured = twoincCompanyCapture.capturedFieldIds();
    for (let inp of checkoutInputs) {
      // A snapshot written by the release before this one still carries a
      // company, and that browser session survives the upgrade.
      if (captured.indexOf(inp.id) >= 0) continue;
      // Load all other fields
      if (inp.htmlTag === "INPUT") {
        if (inp.val && ["text", "tel", "email", "hidden"].indexOf(inp.type) >= 0) {
          if (document.querySelector("#" + inp.id) && !document.querySelector("#" + inp.id).value) {
            document.querySelector("#" + inp.id).value = inp.val;
          }
        } else if (inp.type === "radio") {
          // The payment method is the WooCommerce session's choice, rendered
          // as the checked radio: replaying the stored one would re-select Two
          // for a buyer it declined, who came back to pay another way
          // (TWO-27397), and would open Klarna Checkout over the page.
          if (inp.name === "payment_method") continue;
          if (document.querySelector("#" + inp.id)) {
            document.querySelector("#" + inp.id).click();
          }
        } else if (inp.type === "checkbox") {
          if (document.querySelector("#" + inp.id)) {
            document.querySelector("#" + inp.id).click();
          }
        }
      } else if (inp.htmlTag === "SPAN") {
        if (inp.parentLabel && inp.html) {
          if (document.querySelector("#" + inp.id)) {
            document.querySelector("#" + inp.id).remove();
          }
          let parentNode = document.querySelector('[aria-labelledby="' + inp.parentLabel + '"]');
          if (parentNode) {
            parentNode.innerHTML = inp.html + parentNode.innerHTML;
          }
          if (inp.subs && inp.subs.length > 0) {
            setTimeout(
              function (inp) {
                let elem = document.querySelector("#" + inp.id);
                if (elem) {
                  for (let sub of inp.subs) {
                    elem.innerHTML += sub;
                  }
                }
              },
              1000,
              inp
            );
          }
        }
      } else if (inp.htmlTag === "SELECT") {
        if (inp.val && inp.optionHtml) {
          let selectElem = document.querySelector("#" + inp.id);
          if (selectElem) {
            if (!selectElem.querySelector('option:not([value=""])')) {
              selectElem.innerHTML = inp.optionHtml + selectElem.innerHTML;
            }
            selectElem.value = inp.val;
          }
        }
      }
    }
  },
  /**
   * The company the page was rendered with: this cart's capture, this order's,
   * or the merchant's own.
   *
   * Withheld, name and number alike, unless it was remembered under the
   * country the billing address holds now (TWO-26286): replayed under another
   * country, its number would be sent paired with that country. A company
   * remembered before the country was kept carries none and is withheld too,
   * so the buyer picks it once more. A name alone is no capture and is kept,
   * and so is a sole-trader number, as `capturedCountry()` explains, and the
   * company of the order being paid.
   */
  rememberedCompany: function () {
    const meta = window.twoinc || {};
    const remembered = {
      billing_company: twoincUtilHelper.blankToEmpty(meta.billing_company),
      company_id: twoincUtilHelper.blankToEmpty(meta.company_id),
      country: twoincUtilHelper.blankToEmpty(meta.company_country).toUpperCase()
    };
    if (
      remembered.company_id &&
      !twoincUtilHelper.isSyntheticCompanyNumber(remembered.company_id) &&
      // The order-pay page has no billing country to judge against; the order's
      // own company is replayed there as it was placed.
      !meta.order_pay &&
      remembered.country !== twoincAddressRoles.country(twoincAddressRoles.invoice())
    ) {
      return { billing_company: "", company_id: "", country: "" };
    }
    return remembered;
  },
  /**
   * Take a role's capture off the page: number, name, pairing and the name the
   * control shows (TWO-26286).
   *
   * @param {string} role
   * @returns {void}
   */
  dropCapture: function (role) {
    const control = twoincCompanyCapture.controllerFor(role);
    twoincCompanyCapture.write("", "", { role: role });
    control.setDisplayName("");
    // Clearing a capture changes the visible company-name surface (TWO-25503).
    twoincDomHelper.toggleBusinessFields();
    control.renderCompanySummary();
  },
  loadUserMetaInputs: function () {
    const remembered = twoincDomHelper.rememberedCompany();
    if (remembered.billing_company && remembered.company_id) {
      twoincSelectWooHelper.setDisplayName(remembered.billing_company);
      // Both values passed explicitly: `#company_id` is written further down
      // this function, so reading the DOM here would render an empty number.
      twoincSelectWooHelper.renderCompanySummary(remembered.billing_company, remembered.company_id);
    }
    if (document.querySelector("#department") && window.twoinc.department) {
      document.querySelector("#department").value = window.twoinc.department;
    }
    if (document.querySelector("#project") && window.twoinc.project) {
      document.querySelector("#project").value = window.twoinc.project;
    }

    twoincDomHelper.restoreCapturedCompany();
  },
  /**
   * Re-capture a company the page arrived already holding, through the one
   * capture write path (TWO-40), so the restored pair carries its
   * pairing tag — written raw the pair would have none, and the retype
   * guard would read that as "number no longer belongs to this name" and
   * wipe a perfectly good restored capture on the buyer's first keystroke.
   *
   * Called after each of initialize()'s two restore passes, since either
   * can supply the pair: the user-meta echo exists only for a signed-in
   * WordPress user, while a guest's company reaches the DOM without it
   * (WooCommerce's own rendered value, or loadStorageInputs() one call
   * later).
   */
  restoreCapturedCompany: function () {
    // A delivery number no capture on this page wrote can only be WooCommerce
    // replaying an earlier order's, and the shipping address may have moved to
    // another country since. Delivery captures are never replayed, so it is
    // dropped rather than trusted (TWO-26286).
    const delivery = twoincAddressRoles.delivery();
    if (
      twoincCompanyCapture.hasCapture(delivery) &&
      !twoincCompanyCapture.record(delivery).countryPrefix
    ) {
      twoincDomHelper.dropCapture(delivery);
    }
    // A billing capture an earlier restore pass made, whose country the saved
    // inputs have since moved, goes too: kept, it would be painted and then
    // pinned again under the new country below.
    if (twoincCompanyCapture.isFromAnotherCountry(twoincAddressRoles.invoice())) {
      twoincDomHelper.dropCapture(twoincAddressRoles.invoice());
    }

    const remembered = twoincDomHelper.rememberedCompany();
    const metaName = remembered.billing_company;
    const metaId = remembered.company_id;
    const domName = twoincCompanyCapture.nameField().val();
    const domId = twoincCompanyCapture.numberField().val();

    // Both halves from one source, never a half from each — a tag mixing
    // one restore's name with another's number would describe a company
    // that never existed. The source holding a number wins; the user-meta
    // echo breaks the tie as the more deliberate record.
    const fromUserMeta = Boolean(metaId) || (Boolean(metaName) && !domId);
    const restoredName = fromUserMeta ? metaName : domName;
    const restoredId = fromUserMeta ? metaId : domId;

    // Nothing to restore without a number, unless the echo is the source
    // (a name alone there is still a deliberate manual-entry record). A
    // bare name in the FIELD is not: initialize() can run after the buyer
    // has typed, and stamping plugin provenance on their own typing would
    // let a later country switch clear it as plugin-written.
    if (!restoredId && !(fromUserMeta && restoredName)) return;

    // The remembered company's own country, which `rememberedCompany()` has
    // already matched to the form's. A pair the form itself holds was
    // rendered with the country beside it, so it takes the form's.
    twoincCompanyCapture.write(
      restoredName,
      restoredId,
      fromUserMeta ? { country: remembered.country } : undefined
    );

    // Paint the restored name into the search field too. It is the visible
    // company-NAME surface for a restored capture and `toggleBusinessFields()`
    // hides the native field that would otherwise display it, so an unpainted
    // field left a returning guest looking at a watermark over a hidden field
    // holding their own company.
    if (restoredName) twoincSelectWooHelper.setDisplayName(restoredName);

    // A restored sole trader: this restore path writes straight to the
    // capture layer above rather than through `twoincSoleTrader.setCompany()`
    // (the only place that sets `mode`/`soleTraderAdopted` and syncs the
    // "select a different sole trader" link), so without this a returning
    // buyer has no way back into a fresh signup.
    //
    // Keyed on the RECORDED capture mode, never on the number's shape: a
    // `TWO:` identifier is minted for registered companies in some countries
    // too, so a shape test reads those buyers as sole traders. With no record
    // — a capture predating one, or a fresh browser session behind a user-meta
    // echo — nothing is adopted, which is the safe direction.
    if (twoincCompanyCapture.recallCaptureMode(restoredName, restoredId) === "sole_trader") {
      twoincSoleTrader.mode = "sole_trader";
      twoincSoleTrader.soleTraderAdopted = true;
      twoincSoleTrader.syncDifferentSoleTraderLink();
    }

    // Re-evaluate the company fields: the write above changes what
    // `#company_id`'s visibility depends on (TWO-25326). Kept here
    // rather than at the initialize() call site so the re-toggle can't be
    // separated from the write by a later reordering.
    twoincDomHelper.toggleBusinessFields();
  },
  /** Id of current or parent theme, or undefined if not found. */
  getThemeBase: function () {
    if (jQuery("#webtron-css-css").length > 0) {
      return "webtron";
    } else if (jQuery("#biagiotti-mikado-default-style-css").length > 0) {
      return "biagiotti-mikado";
    } else if (jQuery("#kava-theme-style-css").length > 0) {
      return "kava";
    } else if (jQuery("#storefront-style-inline-css").length > 0) {
      return "storefront";
    } else if (jQuery("#divi-style-css").length > 0) {
      return "divi";
    } else if (jQuery("#kalium-style-css-css").length > 0) {
      return "kalium";
    } else if (jQuery("#flatsome-style-css").length > 0) {
      return "flatsome";
    } else if (jQuery("#shopkeeper-styles-css").length > 0) {
      return "shopkeeper";
    }
  },
  insertCustomCss: function () {
    let themeBase = twoincDomHelper.getThemeBase();
    if (themeBase) {
      jQuery("head").append(
        '<link href="' +
          window.twoinc.twoinc_plugin_url +
          "assets/css/c-" +
          themeBase +
          '.css" type="text/css" rel="stylesheet" />'
      );
    }
  }
};

/**
 * Payment terms chip selector — presentation only (TWO-24751).
 *
 * All business logic (term availability, fee quoting, selection
 * validation) lives in WC_Twoinc_Payment_Terms; this module renders the
 * data the wc-ajax endpoints return and posts the buyer's selection back.
 */
let twoincTermChips = {
  fees: {},
  feesLoaded: false,
  // The term a commit is about to post, or `null` when the committed
  // selection is the whole truth.
  pendingTerm: null,
  commitTimer: null,
  // Long enough to cover a fast arrow sweep across the row, short enough that
  // a buyer who stops on a chip sees the total follow almost at once.
  commitDelayMs: 500,

  config: function () {
    return (window.twoinc && window.twoinc.payment_terms) || { enabled: false };
  },

  /**
   * Re-render the chips after every checkout update (cart changes move
   * the fee quotes, so re-fetch then re-render).
   */
  refresh: function () {
    const cfg = twoincTermChips.config();
    const $container = jQuery(".twoinc-term-chips");
    if (!cfg.enabled || !cfg.terms || cfg.terms.length === 0 || $container.length === 0) {
      // Nothing to offer: make sure a heading left over from an earlier
      // checkout update does not sit above an empty container.
      jQuery(".twoinc-term-chips-heading").addClass("hidden").text("");
      return;
    }
    $container.removeClass("hidden");

    const willFetchFees = Boolean(cfg.offset_pricing_enabled && cfg.fees_url);
    // A checkout update invalidates the previous quotes, so show the
    // loading dots again until the fresh quotes arrive. When no fetch
    // will happen, skip straight to the settled (no-fee) state.
    // Cleared here so every re-render without a fresh quote finds an empty map.
    twoincTermChips.fees = {};
    twoincTermChips.feesLoaded = !willFetchFees;
    twoincTermChips.render(cfg.terms, cfg.selected);

    if (willFetchFees) {
      jQuery
        .post(cfg.fees_url, { csrf_token: cfg.csrf_token })
        .done(function (response) {
          twoincTermChips.feesLoaded = true;
          if (response && response.success && response.data) {
            twoincTermChips.fees = response.data.fees || {};
            twoincTermChips.render(response.data.terms, response.data.selected);
          } else {
            twoincTermChips.render(cfg.terms, cfg.selected);
          }
        })
        .fail(function () {
          // Fee labels are decorative: chips stay usable without them.
          // Re-render to settle the loading dots into the no-fee state.
          twoincTermChips.feesLoaded = true;
          twoincTermChips.render(cfg.terms, cfg.selected);
        });
    }
  },

  /**
   * One term's amount as the chip shows it, or '' when the quote did not price
   * that term. buyer_fee_share_display carries the currency SYMBOL in the
   * store's position; amount plus currency CODE is the degraded fallback for a
   * response that predates that field. A formatted zero for an unpriced term
   * is a wrong figure rather than a missing one.
   */
  feeLabel: function (days) {
    const fee = twoincTermChips.fees[days];
    if (fee && fee.buyer_fee_share_display) {
      return fee.buyer_fee_share_display;
    }
    if (fee && fee.buyer_fee_share !== undefined) {
      return fee.buyer_fee_share + " " + fee.currency;
    }
    return "";
  },

  render: function (terms, selected) {
    const $container = jQuery(".twoinc-term-chips");
    if ($container.length === 0) return;
    // The rebuild below replaces every chip, so a chip the buyer is on is
    // destroyed and focus falls to the body. Read before emptying the
    // container, which moves activeElement to the body.
    const focusedDays = jQuery.contains($container[0], document.activeElement)
      ? jQuery(document.activeElement).attr("data-days")
      : undefined;
    $container.empty();

    const cfg = twoincTermChips.config();
    const single = terms.length === 1;
    // A commit still waiting out a sweep is the buyer's real choice, so an
    // unrelated checkout update must not re-render the chips back onto the
    // committed term.
    const checkedTerm =
      twoincTermChips.pendingTerm !== null && terms.indexOf(twoincTermChips.pendingTerm) !== -1
        ? twoincTermChips.pendingTerm
        : selected;
    const focusableTerm = twoincTermChips.focusableTerm(
      terms,
      checkedTerm,
      focusedDays === undefined ? undefined : parseInt(focusedDays, 10)
    );

    // Whether a fee shows is decided over the whole offered set, never per
    // chip — the rule every platform follows. An unresolved quote counts as
    // zero.
    const allFeesZero = terms.every(function (days) {
      const fee = twoincTermChips.fees[days];
      return (fee ? parseFloat(fee.buyer_fee_share) || 0 : 0) < 0.005;
    });

    // Shown whenever any chip is: a chip's text states only the term, so this
    // is what names the radiogroup, one term or several.
    const $heading = jQuery(".twoinc-term-chips-heading");
    if (terms.length === 0) {
      $heading.addClass("hidden").text("");
    } else {
      $heading.text(cfg.heading || "").removeClass("hidden");
    }

    terms.forEach(function (days) {
      // One predicate behind the tick and the exposed state, so the two
      // cannot drift apart.
      const isSelected = days === checkedTerm;
      const $chip = jQuery("<button>", {
        type: "button",
        class:
          "twoinc-term-chip" +
          (isSelected ? " twoinc-term-chip--selected" : "") +
          (single ? " twoinc-term-chip--single" : ""),
        role: "radio",
        "aria-checked": isSelected ? "true" : "false",
        // The group is a single tab stop: only the chip the keyboard would
        // arrive on is tabbable.
        tabindex: days === focusableTerm ? 0 : -1,
        "data-days": days,
        disabled: single
      });
      const daysLabel = twoincTermChips.labelTemplate(cfg).replace("%s", days);
      $chip.append(jQuery("<span>", { class: "twoinc-term-chip__days", text: daysLabel }));

      // The amount this chip will show: blank while the quote is in flight,
      // when the whole offered set quotes nothing, and when the quote did not
      // price this term.
      const feeLabel =
        twoincTermChips.feesLoaded && !allFeesZero ? twoincTermChips.feeLabel(days) : "";

      // Only under end-of-month terms: under standard terms the visible text
      // already says it, and a name restating it risks WCAG 2.5.3.
      const explanation = twoincTermChips.explanation(cfg, days, feeLabel);
      if (explanation) {
        $chip.attr({ title: explanation, "aria-label": explanation });
      }

      if (!twoincTermChips.feesLoaded) {
        // Fee quote in flight: show animated loading dots instead of a blank
        // chip. Never render the configured rate — only the real quoted amount
        // once it arrives. twoinc-dots carries the shared dot-pulse styling;
        // the BEM class stays as the chip-scoped hook. Appearance is unchanged.
        // It used to be shared with the order-intent loader, which paints the
        // spinner GIF now — this is its only consumer.
        const $loading = jQuery("<span>", {
          class: "twoinc-term-chip__loading twoinc-dots",
          "aria-hidden": "true"
        });
        for (let i = 0; i < 3; i++) {
          $loading.append(jQuery("<span>", { text: "." }));
        }
        $chip.append($loading);
      } else if (feeLabel !== "") {
        $chip.append(jQuery("<span>", { class: "twoinc-term-chip__fee", text: "+" + feeLabel }));
      }
      if (!single) {
        $chip.on("click", function () {
          twoincTermChips.select(days);
        });
      }
      $container.append($chip);
    });

    // Put focus back on the rebuilt chip carrying the same term. Focus outside
    // the group is left alone, and a term the rebuild no longer offers has no
    // equivalent chip to return to.
    if (focusedDays !== undefined) {
      const $again = $container.find('.twoinc-term-chip[data-days="' + focusedDays + '"]');
      if ($again.length > 0) $again[0].focus();
    }

    // The selection rides the checkout form post so process_payment can
    // validate it without depending on the session.
    let $hidden = $container.find("input[name='two_selected_term']");
    if ($hidden.length === 0) {
      $hidden = jQuery("<input>", { type: "hidden", name: "two_selected_term" });
      $container.append($hidden);
    }
    $hidden.val(checkedTerm);
  },

  /**
   * The chip's visible-text template, the same one term or several. An
   * end-of-month term falls due that many days after the end of the month, so
   * the bare day count states the wrong due date for it.
   *
   * Both templates come from PHP, already translated. The fallbacks degrade to
   * the SHORTER localised form rather than to an English sentence: an English
   * literal here renders as plausible copy on a non-English shop and hides the
   * fact that the label never arrived, which is the failure class TWO-25270 was
   * (heading does the same, falling back to '' rather than to English).
   *
   * @param {Object} cfg window.twoinc.payment_terms
   * @returns {string}
   */
  labelTemplate: function (cfg) {
    if (cfg.eom) {
      return cfg.days_label_eom || "EOM+%s";
    }
    return cfg.days_label || "%s";
  },

  /**
   * What "EOM+30" means, spelled out, and empty under standard terms. Opens
   * with the visible token: WCAG 2.5.3 requires the accessible name to contain
   * the visible text. An aria-label replaces the whole accessible name, so a
   * priced chip states its amount too, or the amount inside it is announced
   * nowhere. Each wording is one translated sentence, never assembled.
   *
   * @param {Object} cfg window.twoinc.payment_terms
   * @param {number} days the term
   * @param {string} [feeText] the formatted amount, unprefixed and blank unless
   *     the chip displays one
   * @returns {string}
   */
  explanation: function (cfg, days, feeText) {
    if (!cfg.eom) {
      return "";
    }
    if (feeText && cfg.eom_explainer_fee) {
      return cfg.eom_explainer_fee.split("%1$s").join(days).split("%2$s").join(feeText);
    }
    if (!cfg.eom_explainer) {
      return "";
    }
    return cfg.eom_explainer.split("%s").join(days);
  },

  /**
   * The term the group's single tab stop sits on. The focused chip wins over
   * the checked one: leaving the tab stop elsewhere would send a Shift-Tab back
   * into the group to a different chip than the one outlined. A
   * selection matching no offered term falls back to the first, so the group
   * cannot leave the tab order altogether.
   *
   * @param {number[]} terms offered day counts
   * @param {number} selected the checked term
   * @param {number} [focused] the term the focused chip carries, if any
   * @returns {number|undefined}
   */
  focusableTerm: function (terms, selected, focused) {
    if (focused !== undefined && terms.indexOf(focused) !== -1) {
      return focused;
    }
    return terms.indexOf(selected) === -1 ? terms[0] : selected;
  },

  /**
   * The radio-group keyboard contract the chips' roles advertise:
   * the arrow keys move the checked term and the focus together, Home and End
   * jump to the ends, and both ends wrap. Modified arrow keys are left to the
   * browser, or the group swallows shortcuts such as Alt+Left for "back".
   *
   * @param {JQuery.KeyDownEvent} event
   */
  onKeydown: function (event) {
    if (event.altKey || event.ctrlKey || event.metaKey) return;

    const $chips = jQuery(event.currentTarget).find(".twoinc-term-chip").not(":disabled");
    if ($chips.length < 2) return;

    // Focus can sit outside the chips when the group is entered by a click on
    // its padding, so the tab stop stands in for "where the keyboard is".
    let current = $chips.index(document.activeElement);
    if (current === -1) current = Math.max($chips.index($chips.filter('[tabindex="0"]')), 0);

    let next;
    switch (event.key) {
      case "ArrowRight":
      case "ArrowDown":
        next = (current + 1) % $chips.length;
        break;
      case "ArrowLeft":
      case "ArrowUp":
        next = (current - 1 + $chips.length) % $chips.length;
        break;
      case "Home":
        next = 0;
        break;
      case "End":
        next = $chips.length - 1;
        break;
      default:
        return;
    }
    event.preventDefault();
    twoincTermChips.moveTo($chips.eq(next));
  },

  /**
   * Move the checked state, the tab stop and the focus onto one chip, in
   * place. Re-rendering here would destroy the chip the focus just landed on.
   *
   * @param {JQuery} $chip the chip to check
   */
  moveTo: function ($chip) {
    const days = parseInt($chip.attr("data-days"), 10);
    const $container = $chip.closest(".twoinc-term-chips");

    $container.find(".twoinc-term-chip").each(function () {
      const isSelected = this === $chip[0];
      jQuery(this)
        .toggleClass("twoinc-term-chip--selected", isSelected)
        .attr({ "aria-checked": isSelected ? "true" : "false", tabindex: isSelected ? 0 : -1 });
    });
    $container.find("input[name='two_selected_term']").val(days);
    $chip[0].focus();
    twoincTermChips.commit(days);
  },

  /**
   * Post the buyer's term once the sweep settles. Selection follows focus, so
   * every arrow key changes the term, and committing each one would cost a
   * selection post, a full checkout update and a fresh fee quote per
   * keystroke. The hidden field is already current and is what the order is
   * composed on, so the wait costs only the displayed total.
   *
   * @param {number} days the term to commit
   */
  commit: function (days) {
    clearTimeout(twoincTermChips.commitTimer);
    // A sweep that comes back to the term the server already holds has nothing
    // to commit, and posting it would cost a checkout update for no change.
    if (days === twoincTermChips.config().selected) {
      twoincTermChips.pendingTerm = null;
      return;
    }
    twoincTermChips.pendingTerm = days;
    twoincTermChips.commitTimer = setTimeout(function () {
      twoincTermChips.select(days);
    }, twoincTermChips.commitDelayMs);
  },

  /**
   * Take on the offered set and the selected term the server answered a
   * refusal with, and re-render. An answer without them (a bad nonce) only
   * re-renders from what the page already holds.
   *
   * @param {Object|string} held the refusal's data
   */
  adoptRefusal: function (held) {
    const cfg = twoincTermChips.config();
    if (held && Array.isArray(held.terms)) {
      cfg.terms = held.terms.map(Number);
      cfg.selected = held.selected;
    }
    twoincTermChips.refresh();
  },

  /**
   * Re-read what the server holds after a failed submit. A failed submit does
   * not update the checkout, and the chips are drawn from the page's own
   * bootstrap, so a term withdrawn since the page loaded would be ticked again
   * and refused again on every retry. Day 0 is never offered, so the answer is
   * always the refusal, which carries the live offered set and selected term.
   */
  resync: function () {
    const cfg = twoincTermChips.config();
    if (!cfg.enabled || !cfg.select_url) return;
    jQuery.post(cfg.select_url, { days: 0, csrf_token: cfg.csrf_token }).done(function (response) {
      if (response && response.success === false) twoincTermChips.adoptRefusal(response.data);
    });
  },

  select: function (days) {
    // Supersedes a keyboard commit still waiting out its sweep.
    clearTimeout(twoincTermChips.commitTimer);
    twoincTermChips.pendingTerm = days;

    const cfg = twoincTermChips.config();
    if (!cfg.select_url) return;
    jQuery
      .post(cfg.select_url, { days: days, csrf_token: cfg.csrf_token })
      .done(function (response) {
        // Only where this response is still the latest word: a newer
        // selection made mid-flight must survive the older one landing.
        if (twoincTermChips.pendingTerm === days) twoincTermChips.pendingTerm = null;
        if (response && response.success && response.data) {
          cfg.selected = response.data.selected;
          // Recalculate totals so the offset fee follows the new term;
          // updated_checkout then re-renders the chips.
          jQuery(document.body).trigger("update_checkout");
        } else if (response && response.success === false) {
          // The server refused the term (the merchant no longer offers it) and
          // recorded nothing: take on what it holds, so the tick and the field
          // the order is composed on never sit on a term that will be refused.
          twoincTermChips.adoptRefusal(response.data);
        }
      })
      .fail(function () {
        // Keep the previous selection on failure.
        if (twoincTermChips.pendingTerm === days) twoincTermChips.pendingTerm = null;
      });
  }
};

/**
 * Two's own terms consent: the one gate both checkouts call — classic through
 * `checkout_place_order`, Blocks through `onPaymentSetup`.
 */
let twoincTermsConsent = {
  FIELD: "twoinc_terms_accepted",
  checkbox: function () {
    return document.querySelector('input[name="' + twoincTermsConsent.FIELD + '"]');
  },
  isAccepted: function () {
    const box = twoincTermsConsent.checkbox();
    return !!box && box.checked;
  },
  /**
   * The tick, held off the DOM: WooCommerce replaces the whole payment box on
   * every checkout update, which would otherwise silently drop the buyer's
   * consent between ticking it and placing the order.
   */
  accepted: false,
  remember: function () {
    twoincTermsConsent.accepted = twoincTermsConsent.isAccepted();
  },
  restore: function () {
    const box = twoincTermsConsent.checkbox();
    if (box && twoincTermsConsent.accepted) box.checked = true;
  },
  /** The carrier under the name the classic form posts it as. */
  payload: function () {
    const payload = {};
    if (!twoincTermsConsent.checkbox()) return payload;
    payload[twoincTermsConsent.FIELD] = twoincTermsConsent.isAccepted() ? "1" : "";
    return payload;
  },
  message: function () {
    return (window.twoinc && window.twoinc.text && window.twoinc.text.terms_not_accepted) || "";
  },
  showError: function (show) {
    jQuery(".twoinc-terms-error").toggleClass("hidden", !show);
  },
  /** null once consent is in hand; the refusal sentence otherwise. */
  validate: function () {
    // No box on the page means the brand declared no terms to consent to.
    if (!twoincTermsConsent.checkbox()) return null;
    const accepted = twoincTermsConsent.isAccepted();
    twoincTermsConsent.showError(!accepted);
    return accepted ? null : twoincTermsConsent.message();
  }
};

// Delegated because a checkout update replaces the payment fragment, and with
// it the chip container this listens on. On `document`, not `document.body`:
// this script is enqueued in the head, where there is no body yet and a
// binding on it silently attaches to nothing. Namespaced and unbound first so
// a second evaluation of this script replaces the handler rather than stacking
// a second one that moves the selection twice per key.
jQuery(document)
  .off("keydown.twoincTermChips")
  .on("keydown.twoincTermChips", ".twoinc-term-chips", function (event) {
    twoincTermChips.onKeydown(event);
  });

/**
 * The prefetched autofill answer — the buyer object, or `false` for "nobody
 * on the cookie". `undefined` means unresolved. Not scoped to a country: the
 * buyer on the cookie is the same buyer whatever the checkout's country
 * reads. Shared by every controller because it describes the buyer, not the
 * role: the billing and delivery panels each own an instance, and a signup
 * completed through one must not leave the other prompting the same buyer to
 * sign up again.
 */
let soleTraderAutofillAnswer;

/** Whether a lookup is currently outstanding, so two controllers make one request. */
let soleTraderAutofillPending = false;

/** Set by a rate-limited lookup, page-global like the answer above. */
let soleTraderAutofillBackoffUntil = 0;

/** Marks an address field with the value the plugin itself last wrote there (TWO-26775). */
const ADDRESS_WRITTEN_ATTR = "data-twoinc-written";

/** The shared panel's own class for the cover a refused signup window leaves over the popover (TWO-26775). */
const SIGNUP_PANEL_CLASS = "two-company-dropdown__signup";

/**
 * Sole trader checkout — presentation only (TWO-24754).
 *
 * All business logic (country eligibility, token minting) lives in
 * WC_Twoinc_Sole_Trader; this module renders a Business / Sole trader
 * toggle, suppresses company search in sole-trader mode, opens Two's
 * hosted signup popup, and autofills the company fields from
 * GET /autofill/v1/buyer/current. Mirrors the Magento reference flow.
 */
function createSoleTraderController(companySearch) {
  const controller = {
    mode: "business", // 'business' | 'sole_trader'
    availabilityByCountry: {},
    tokens: null,

    /** Backoff after a 429: callers gate on `!tokens`, so a failed mint otherwise re-mints every render. */
    tokenMintBackoffUntil: 0,
    // Snapshot of twoincCompanyCapture.mode, taken on the way into sole-trader
    // mode and restored on the way out. A buyer can reach sole-trader mode
    // while in manual entry, and without this they'd come back out into
    // `search` instead, with the link back to the picker never shown.
    // `null` means "nothing saved", distinct from every real mode value.
    savedCaptureMode: null,
    messageListenerBound: false,
    /** @type {Function|null} the bound `message` listener, so it can be removed */
    messageHandler: null,
    /** @type {Function|null} the capture-phase `focusin` listener, `bindFocusinListener`'s */
    focusinHandler: null,
    /** @type {Function|null} the capture-phase `mousedown` listener bound beside it */
    pressHandler: null,
    /** @type {Function|null} the capture-phase `mouseup` listener that hands the press to `settlePress` */
    releaseHandler: null,
    /** @type {Object|null} the press `pressHandler` noted, until its release */
    pendingPress: null,
    /** @type {boolean} whether the last launch found focus held somewhere — the settle then gives it back */
    restoreOnSettle: false,
    /** @type {Element|null} the control a launch took focus from, given it back once the popup settles */
    refocusOnSettle: null,
    /** @type {Element|null} the company field a launch parked focus on, for the flight's whole life; the focusin rules read it as their own */
    parkedFocus: null,
    /**
     * How many sole-trader round trips are outstanding (TWO-40).
     *
     * A COUNT, not a boolean: a re-signup can be launched while an earlier
     * popup's own close poll is still running, so two flights overlap. A
     * boolean would take the busy state down at the first settle and leave the
     * second running invisibly.
     *
     * Wired to the real async duration — every terminal branch of the call graph
     * settles its own flight — never to a fixed timeout. This exact feature
     * upstream had stuck-forever spinners on two separate abandon/retry paths,
     * so every `cb(...)` below is a settle point.
     *
     * Held by `watchPopupClose()` for as long as the signup popup itself is
     * open, and by the ACCEPTED handler across its own buyer lookup.
     */
    flightDepth: 0,

    /**
     * Re-entrancy guard on the signup popup (TWO-40): without it a double
     * click opens a second popup over the first. Released when the popup
     * call returns, not when the popup closes — holding it until signup
     * finishes would strand the buyer if they closed the window by hand.
     */
    openingSignup: false,

    /**
     * True once `setCompany()` has actually adopted a company while in
     * sole-trader mode this time through (TWO-40). Reset by every
     * `setMode()` call. `watchPopupClose()`'s "did the buyer abandon this
     * popup with nothing captured" check reads this instead of `#company_id`'s
     * raw value, since that field can already hold an unrelated id from an
     * earlier capture that `setMode("sole_trader")` never clears.
     */
    soleTraderAdopted: false,

    /**
     * How many "select a different sole trader" re-signups are outstanding
     * (TWO-40). `soleTraderAdopted` is a one-way latch set by the first
     * adoption and never cleared except by `setMode()`, which a re-signup
     * never calls — so without this count, `isDeciding()` would read the
     * stale `true` as "already settled" during a re-signup's own flight,
     * letting the Business chip revert mode and clear fields mid-signup.
     *
     * A count, not a boolean: two re-signups can be genuinely concurrent
     * (close one, re-click within the same poll window), and a boolean would
     * let the first popup's stale poll clear state the second still needs.
     * Incremented by `launchSignup` per re-signup opened; decremented exactly
     * once per popup by that popup's own decrement owner. Clamped at zero.
     */
    soleTraderReconfirmingCount: 0,

    /**
     * True while the ACCEPTED-postMessage handler's own `fetchCurrentBuyer()`
     * is in flight (TWO-40). Popup-close detection is a poll with no
     * cooperation from the popup, so the buyer can close the window the
     * instant "ACCEPTED" is posted, well before this fetch resolves and
     * writes `#company_id` — without this flag `watchPopupClose()`'s poll
     * could revert to business out from under a signup about to complete.
     */
    signupConfirming: false,

    /**
     * One record per live `watchPopupClose` poll: `{ id, win, isReconfirming,
     * decided }`. `id` is the `setInterval` handle; `win` is the popup, which
     * lets an inbound message be attributed to the record that sent it.
     * `decided` is the popup's own outcome, distinct from the global
     * `soleTraderAdopted`/`soleTraderReconfirmingCount` state another popup
     * can move while this one is still open — so an accepted-then-closed
     * popup can't spend two decrements against its one increment.
     *
     * Two or more records can be undecided at once: `launchSignup` refuses
     * only a live undecided popup, so a hand-closed one stays in this list
     * until its own poll notices. `findPopupWatcher` owns the attribution.
     */
    activePopupWatchers: [],

    /**
     * A signup popup has been opened during this flow, so the company-search
     * dropdown must be closed if it's open once the flow completes. A flag
     * rather than a call at popup-open time because the close belongs at the
     * end of the flow — consumed exactly once at depth zero, so any number of
     * nested flights resolve to one close.
     */
    closeDropdownOnSettle: false,

    /** DOM id of the "select a different sole trader" link (TWO-40). */

    config: function () {
      return (window.twoinc && window.twoinc.sole_trader) || {};
    },

    // Delegated rather than a second copy of the same two lines (TWO-24867):
    // sole-trader availability is decided per country and cached per country,
    // so it disagreeing with the country the search and the change guard use
    // would be a cache keyed on one answer and read with another.
    currentCountry: function () {
      return companySearch.currentCountry();
    },

    isAvailable: function () {
      const country = controller.currentCountry();
      return controller.availabilityByCountry[country] === true;
    },

    /** Countries whose availability answer is still on the wire. */
    pendingAvailability: {},

    availabilityIsPending: function () {
      return controller.pendingAvailability[controller.currentCountry()] === true;
    },

    /**
     * Re-evaluate the toggle after every checkout update or country change.
     * Availability is decided server-side by the registry answer for the
     * billing country (there is no merchant toggle — TWO-25163); responses
     * are cached per country for the page's lifetime.
     */
    refresh: function () {
      const cfg = controller.config();
      const $noteSlot = jQuery("." + companySearch.soleTraderNoteSlotClass);
      if (!cfg.availability_url || $noteSlot.length === 0) {
        controller.hide();
        return;
      }
      const country = controller.currentCountry();
      if (!country) {
        controller.hide();
        return;
      }
      if (country in controller.availabilityByCountry) {
        controller.apply(controller.availabilityByCountry[country]);
        return;
      }
      if (controller.availabilityIsPending()) return;
      controller.pendingAvailability[country] = true;
      jQuery
        .get(cfg.availability_url, { country: country, csrf_token: cfg.csrf_token })
        // Registered first, so the handlers below run with the flag already
        // cleared — they are what re-reads it.
        .always(function () {
          delete controller.pendingAvailability[country];
        })
        .done(function (response) {
          const available = !!(
            response &&
            response.success &&
            response.data &&
            response.data.available
          );
          controller.availabilityByCountry[country] = available;
          // The buyer may have changed country while the request was in
          // flight; only apply if the answer is still for the current one.
          if (controller.currentCountry() === country) {
            controller.apply(available);
          }
        })
        .fail(function (jqXHR) {
          // A 429 caches like an answer, or every `updated_checkout` re-requests
          // into the limit. Other failures stay uncached: a cached "no" would
          // hide sole trader all page over one dropped connection.
          if (jqXHR && jqXHR.status === 429) {
            controller.availabilityByCountry[country] = false;
            window.setTimeout(function () {
              delete controller.availabilityByCountry[country];
            }, twoincUtilHelper.retryAfterMs(jqXHR));
          }
          // Fail-soft: no sole trader option, checkout proceeds as business.
          if (controller.currentCountry() === country) {
            controller.apply(false);
          }
        });
    },

    apply: function (available) {
      if (available) {
        controller.render();
      } else {
        controller.hide();
      }
      // The mode chip lives inside the company-search panel, not here —
      // re-sync so an availability change while it's open adds/removes live,
      // and so a country left with no mode at all drops the control.
      companySearch.syncModeChips();
      companySearch.syncCompanySearchOffered();
    },

    hide: function () {
      jQuery("." + companySearch.soleTraderNoteSlotClass)
        .addClass("hidden")
        .empty();
      jQuery("#" + companySearch.differentSoleTraderBtnId).hide();
      twoincDomHelper.syncCompanyAffordanceSpacing();
      // Refused while `isBusy()`, same as the Business chip: this runs from
      // `refresh()` on every `updated_checkout` (coupon, shipping, quantity —
      // not only country), so an unconditional revert would drop a signup
      // still completing in the popup. `watchPopupClose` re-checks adoption
      // once it settles, so deferring here loses nothing.
      if (controller.mode === "sole_trader" && !controller.isBusy()) {
        controller.setMode("business");
      }
    },

    render: function () {
      const $container = jQuery("." + companySearch.soleTraderNoteSlotClass);
      $container.empty().removeClass("hidden");

      // The slot holds only the error line now: a refused signup window gets
      // the panel over the popover instead of a link here (TWO-26775). The mode
      // chips render as children of the company-search panel, see
      // TwoCompanySearch#chips().

      // Mint happens once, eagerly, from `Twoinc#initialize()` (see
      // `primeTokens`) — not here, so the toggle becoming visible for a
      // country never gates or re-triggers it. Re-sync in case the eager
      // mint already landed (or lands later): a sole trader restored from a
      // previous order is adopted before any mint completes, and this link
      // only shows once `tokens` is real.
      controller.syncDifferentSoleTraderLink();
      // Not tied to the mint itself: `prefetchAutofill` self-guards
      // (pending/held/backoff), so retrying it on every render — including
      // one under a country the toggle just moved to — costs nothing and
      // catches an answer that arrives after the eager mint already ran.
      controller.prefetchAutofill();
    },

    /**
     * Mint the delegation + autofill tokens unconditionally, at checkout
     * load (TWO-40) — never gated on the currently selected billing/shipping
     * country, so the toggle becoming visible for a country never has to
     * wait on a mint. Called from `Twoinc#initialize()`, itself a run-once
     * guarded by `isInitialized`; the `!controller.tokens` guard here still
     * matters for the (harmless) case of a second call before the first
     * mint has resolved.
     */
    primeTokens: function () {
      if (controller.tokens) return;
      controller.fetchTokens(function () {
        controller.syncDifferentSoleTraderLink();
        controller.prefetchAutofill();
      });
    },

    /**
     * Resolve the autofill answer up front, on the same trigger as the token
     * mint, so the chip click has it already. Holds no flight, for the same
     * reason `refreshTokens` does not.
     */
    prefetchAutofill: function () {
      // A failed mint leaves no tokens, and the lookup then answers `null`
      // unconditionally — latching a false "nobody" over a real registration.
      if (!controller.tokens) return;
      if (soleTraderAutofillPending) return;
      if (controller.heldAutofill() !== null) return;
      if (Date.now() < soleTraderAutofillBackoffUntil) return;
      soleTraderAutofillPending = true;
      controller.fetchCurrentBuyer(function (buyer, failed, response) {
        soleTraderAutofillPending = false;
        // A dropped request is not an answer: held, it would latch "nobody"
        // for the life of the page and block the next render's retry. A rate
        // limit is the one failure retrying makes worse.
        if (failed) {
          // `Retry-After` is not CORS-safelisted and this request is
          // cross-origin, so the server's own value is unreadable here —
          // `retryAfterMs`'s default stands in.
          if (response && response.status === 429) {
            soleTraderAutofillBackoffUntil = Date.now() + twoincUtilHelper.retryAfterMs();
          }
          return;
        }
        controller.holdAutofill(buyer || false);
      });
    },

    /** @returns {Object|boolean|null} the held answer, `null` if none */
    heldAutofill: function () {
      return soleTraderAutofillAnswer === undefined ? null : soleTraderAutofillAnswer;
    },

    holdAutofill: function (buyer) {
      soleTraderAutofillAnswer = buyer;
    },

    /**
     * Selected-chip state, delegated to the group's own owner — the chips live
     * inside the company-search panel, not here.
     */
    updateChips: function () {
      companySearch.syncModeChips();
    },

    /** @returns {boolean} whether the blocked-popup panel is on screen */
    signupPanelIsUp: function () {
      const popover = controller.ownPopover();
      return !!popover && !!popover.querySelector("." + SIGNUP_PANEL_CLASS);
    },

    /**
     * The browser refused the signup window (TWO-26775). The autofill prefetch
     * keeps the open out of the click's own gesture, so a popup blocker can
     * refuse it; the shared panel then covers the popover with one button,
     * whose click is a gesture of its own and opens the window with the tokens
     * already held. The panel itself takes it down on any chip or mode change
     * and when the popover closes; a window opening takes it down here.
     *
     * @param {Object} [options] the refused launch's own options, replayed
     */
    showSignupPanel: function (options) {
      const panel = companySearch.panel;
      if (!panel || typeof panel.showSignupPanel !== "function") return;
      const caption =
        (controller.config().text && controller.config().text.signup_panel) ||
        "Sign up or log in as a sole trader";
      // The popover is what the panel stands on, so no settle may close it.
      controller.closeDropdownOnSettle = false;
      panel.showSignupPanel(caption, function () {
        controller.launchSignup(options);
      });
    },

    removeSignupPanel: function () {
      const panel = companySearch.panel;
      if (panel && typeof panel.hideSignupPanel === "function") panel.hideSignupPanel();
    },

    /**
     * Leave a sole-trader detour that adopted nothing and has nothing left in
     * flight, clearing nothing: the mode goes back to what the stored capture
     * says (TWO-26775).
     */
    settleUnadopted: function () {
      if (controller.mode !== "sole_trader" || controller.soleTraderAdopted) return;
      if (controller.isBusy() || controller.signupPanelIsUp()) return;
      controller.setMode("business");
    },

    /**
     * A sole-trader round trip has started (TWO-40). The busy state is
     * shown over the company-NAME field — the same in-field spinner an
     * ordinary company search uses — rather than in the query row it hides,
     * so it's visible for the link-click entry point too, which never has a
     * dropdown open to paint in.
     */
    beginFlight: function () {
      controller.flightDepth += 1;
      if (controller.flightDepth === 1) {
        // The note slot and the chip group — the two places busy state is
        // ever visible. Both scoped to THIS instance: the note-slot class is
        // per-instance, and the chip row is found within this instance's own
        // field wrap, since every instance's panel shares the same chip-row
        // class (TWO-40).
        jQuery("." + companySearch.soleTraderNoteSlotClass)
          .add(companySearch.modeChipsNode())
          .addClass("twoinc-sole-trader-toggle--busy");
      }
      companySearch.syncSoleTraderSurfaces();
    },

    /**
     * A sole-trader round trip has reached a terminal state — success, failure,
     * retry-exhausted or abandoned. Every branch that can end one calls this.
     *
     * Clamped at zero so an unbalanced settle cannot drive the count negative
     * and make a subsequent genuine flight invisible.
     *
     * Depth reaching zero IS "the flow is complete" in the sense the spinner and
     * the dropdown close are gated on: the popup's own watcher
     * holds a flight until the window is gone, and the ACCEPTED handler holds a
     * second one across `fetchCurrentBuyer` until `setCompany()` has written the
     * company name and number. Nothing else has to be joined up for it —
     * `flightDepth` already counts both, and it is only zero once every one of
     * them has finished.
     *
     * @returns {void}
     */
    settleFlight: function () {
      controller.flightDepth = Math.max(0, controller.flightDepth - 1);
      if (controller.flightDepth === 0) {
        jQuery("." + companySearch.soleTraderNoteSlotClass)
          .add(companySearch.modeChipsNode())
          .removeClass("twoinc-sole-trader-toggle--busy");
        if (controller.closeDropdownOnSettle) {
          controller.closeDropdownOnSettle = false;
          // This path places focus itself, once the popup has gone: the
          // launcher that held it, or the company field, whose own opener then
          // brings the picker back (TWO-25658).
          companySearch.closeCompanySearchDropdown({ returnFocus: false });
        }
      }
      companySearch.syncSoleTraderSurfaces();
    },

    /**
     * The "select a different sole trader" link, built hidden on first use
     * (TWO-40). Same visual slot and shape as the "search for company"
     * link manual entry already offers. One link covers both "pick a
     * different existing registration" and "register a new one" — that
     * choice happens inside the hosted signup's own UI.
     */
    getDifferentSoleTraderBtnNode: function () {
      const id = companySearch.differentSoleTraderBtnId;
      let $btn = jQuery("#" + id);
      if ($btn.length) {
        controller.placeDifferentSoleTraderBtn($btn);
        return $btn;
      }

      $btn = jQuery("<button></button>")
        .attr({ id: id, type: "button" })
        .text(
          (controller.config().text && controller.config().text.select_different) ||
            "Select a different sole trader"
        )
        .hide()
        // Bound directly on the element, click AND Enter/Space, for the same
        // reasons documented on getSearchCompanyBtnNode — a delegated click on
        // document.body was proven not to reach that button live.
        .on("click", function (event) {
          event.preventDefault();
          controller.launchSignup({ autoselect: false });
        })
        .on("keydown", function (event) {
          if (event.which !== 13 && event.which !== 32) return;
          event.preventDefault();
          event.stopPropagation();
          controller.launchSignup({ autoselect: false });
        });

      controller.placeDifferentSoleTraderBtn($btn);
      return $btn;
    },

    /**
     * The slot the "select a different sole trader" link hangs in: the input
     * wrapper INSIDE whichever company-name field is the visible one.
     *
     * TWO-40 makes an adopted sole trader show through the live search
     * widget, so the search row takes the slot whenever it is the visible
     * surface — a button appended inside a hidden field never renders.
     *
     * Inside the row's wrapper rather than after the row (TWO-25503):
     * as a sibling it stacked against the row's own bottom margin and needed a
     * hardcoded negative margin to look right, which over-pulled it onto the
     * field itself. Inside, it sits where `#search_company_btn` already does.
     *
     * @returns {jQuery}
     */
    differentSoleTraderBtnSlot: function () {
      // Follows `companyNameSurface()` in both mount locations rather than
      // deciding once at creation (TWO-25503): this link is built late, only on
      // adoption, so a home chosen at that moment is a home chosen from whatever
      // happened to be visible then — which is how it has twice ended up in the
      // wrong region.
      const helper = companySearch;
      const $surface = helper.companyNameSurface();
      if ($surface.find(helper.companyFieldSelector()).length) {
        return helper.affordanceSlotIn($surface, helper.companyFieldSelector());
      }
      return helper.companyFieldAffordanceSlot();
    },

    /**
     * Re-anchor the link on every call, the same way `getCompanySummaryNode()`
     * does — this runs on every `toggleBusinessFields()`, and the visible
     * company-name surface can have changed since the last one.
     */
    placeDifferentSoleTraderBtn: function ($btn) {
      const $slot = controller.differentSoleTraderBtnSlot();
      // Position as well as parenthood: the link belongs last in the slot, after
      // the input, and anything appended to that slot after it — the company
      // summary on a re-render — leaves it stranded mid-slot otherwise.
      if ($btn.parent()[0] === $slot[0] && $slot.children().last()[0] === $btn[0]) return;
      $slot.append($btn);
    },

    /**
     * Only once there is a sole trader to replace, read off the
     * adoption latch — never `#company_id`, which can still hold an earlier
     * capture's identifier.
     */
    syncDifferentSoleTraderLink: function () {
      const show =
        controller.mode === "sole_trader" && controller.soleTraderAdopted && !!controller.tokens;
      // Built lazily, only when about to be shown: this runs on every mode
      // switch, and building it eagerly would insert a hidden button into
      // the address form of every merchant who never sees this feature.
      if (!show && !jQuery("#" + companySearch.differentSoleTraderBtnId).length) return;
      controller.getDifferentSoleTraderBtnNode().toggle(show);
      twoincDomHelper.syncCompanyAffordanceSpacing();
    },

    /**
     * A mode chip was clicked. Business is immediate; Sole trader switches
     * mode, then adopts the prefetched registration or opens the hosted
     * signup when there is none. Synchronous throughout, in both arms.
     */
    onModeChipClick: function (mode) {
      if (mode === "business") {
        // Reached only from tests today — the Registered company chip carries
        // its own click handler, and that is where this mode's abandon and
        // guard live. Kept as the shared entry point's business arm, matching
        // that handler's guard so calling it cannot diverge from the chip.
        if (!controller.isDeciding()) controller.setMode("business");
        return;
      }
      // Raised, not reopened: `openPopup` targets `_blank`, so a second open would orphan a signup the buyer is part-way through.
      if (controller.refocusOpenPopups()) return;
      // The first click adopts an autofill answer the buyer may not have wanted, so a second is a deliberate request for the popup itself (TWO-25658).
      // `autoselect: false` so the hosted flow offers a choice rather than the registration already adopted.
      if (controller.mode === "sole_trader" && controller.soleTraderAdopted) {
        controller.launchSignup({ autoselect: false });
        return;
      }
      // The mode switch rebuilds the chips, so a chip holding focus is gone before the launch can see it.
      const heldFocus = document.activeElement;
      controller.setMode("sole_trader");
      // Autofill first, hosted signup only when there is nobody to autofill
      // (TWO-40). The answer's subject is a cookie first-party to Two itself,
      // so it can only report a registration this buyer already declared.
      //
      // Read, never fetched: `render()` resolves it, and an unresolved answer
      // means the popup rather than a wait, so both arms stay in the click's
      // own gesture — see `openPopup`.
      // Only a registration under the checkout's own email is applied unasked;
      // anyone else goes through the popup, where the buyer chooses (TWO-26775).
      const held = controller.heldAutofill();
      if (controller.buyerMatchesCheckout(held) && controller.adoptBuyer(held)) return;
      controller.launchSignup(undefined, heldFocus);
    },

    /**
     * Is a sole-trader round trip or a signup popup currently outstanding
     * (TWO-40)? The guard every other way to leave/interrupt sole-trader mode
     * checks before acting: the widget/chips deliberately survive this window,
     * so paths once unreachable while `mode === "sole_trader"` (Business chip,
     * reopenSearch(), an ordinary pick) are reachable now, and acting on them
     * mid-wait races the flow's own resolution.
     */
    isBusy: function () {
      return controller.flightDepth > 0 || controller.activePopupWatchers.length > 0;
    },

    /**
     * Is sole-trader mode still deciding what it is, as opposed to already
     * adopted with `activePopupWatchers` only nonzero because the poll hasn't
     * yet noticed the popup closed? `isBusy()` alone over-blocks a direct exit
     * from sole-trader mode once `soleTraderAdopted` is true and the outcome
     * is already settled. ORed with `soleTraderReconfirming`, since
     * `soleTraderAdopted` is a one-way latch that doesn't turn back off for a
     * "select a different sole trader" re-signup.
     */
    isDeciding: function () {
      return (
        controller.isBusy() &&
        (!controller.soleTraderAdopted || controller.soleTraderReconfirmingCount > 0)
      );
    },

    /**
     * Switch mode and toggle the company-search suppression. No token/buyer
     * work happens here — that is owned by the chip-click handler.
     */
    setMode: function (mode) {
      // Only an actual transition resets adoption/reconfirmation state: a
      // redundant same-mode `setMode("sole_trader")` must not zero a live
      // re-signup's own `soleTraderReconfirmingCount` mid-flight.
      const isTransition = mode !== controller.mode;
      // Read before the reset below: only a sole trader this detour adopted is
      // its own to clear on the way out. One that adopted nothing leaves the
      // name, number and address exactly as the chip click found them
      // (TWO-26775).
      const clearsCapture = controller.soleTraderAdopted;
      controller.mode = mode;
      controller.removeSignupPanel();
      if (isTransition) {
        controller.soleTraderAdopted = false;
        controller.soleTraderReconfirmingCount = 0;
      }
      if (mode === "sole_trader") {
        // Sole trader is its own company-capture mode: it renders through the
        // panel but carries a synthetic id, so neither manual entry nor an
        // ordinary registry pick's surfaces are right for it. Snapshotted first
        // so it can be restored on the way out, and written BEFORE the chip sync
        // below — `selectedMode()` reads both axes, and manual entry wins the tie.
        if (controller.savedCaptureMode === null) {
          controller.savedCaptureMode = twoincCompanyCapture.mode;
        }
        twoincCompanyCapture.mode = "sole_trader";
      }

      controller.updateChips();
      controller.syncDifferentSoleTraderLink();
      // Before the branch below, so a chip click made while the panel is already
      // open hides the query row in the click's own gesture.
      companySearch.syncSoleTraderSurfaces();

      // Nothing is torn down on the way IN: the panel and its spinner have to
      // survive the autofill round trip and the signup popup it can lead to.
      // `lockCapturedFields()` closes the panel once there is a company to show.
      if (mode !== "sole_trader") {
        controller.leaveSoleTraderMode();
        if (clearsCapture) controller.setCompany("", "");
        twoincDomHelper.toggleBusinessFields();
        Twoinc.getInstance().enableCompanySearch();
        // The buyer may have been in manual entry when they switched to sole
        // trader, in which case the restored mode is `manual` and
        // enableCompanySearch just early-returned — without this the link back
        // to search stays hidden with no other route back to the picker.
        if (twoincCompanyCapture.mode === "manual") {
          companySearch.getSearchCompanyBtnNode().show();
          twoincDomHelper.syncCompanyAffordanceSpacing();
        }
      }
    },

    /**
     * The state/DOM bookkeeping every real exit from sole-trader mode needs,
     * regardless of what happens to the search widget on the way out
     * (TWO-40): `setMode`'s own business branch tears the widget down, but
     * a pick made directly off the still-live widget must not also go
     * through that teardown, since it would blank the pick before `write()`
     * ever runs. Split out so both paths share identical "leaving" semantics.
     */
    leaveSoleTraderMode: function () {
      twoincCompanyCapture
        .nameField()
        .add(twoincCompanyCapture.numberFieldSelector())
        .prop("readonly", false);
      if (controller.savedCaptureMode !== null) {
        twoincCompanyCapture.mode = controller.savedCaptureMode;
        controller.savedCaptureMode = null;
      }
      // A popup-close poll left over from a resolved adoption/re-signup keeps
      // `isBusy()`/`isDeciding()` true purely on its own 300ms cadence. This
      // is the one place every caller has already committed to leaving
      // sole-trader mode, so whatever that poll was still going to decide is
      // moot — left running it would race a deferred manual-entry switch,
      // wrongly refusing it while the stale busy state persists.
      controller.abandonSoleTraderFlow();
    },

    /**
     * Give up on everything the sole-trader flow still has outstanding, as
     * one operation: the popup windows and the records tracking them
     * (TWO-40). Called only from `leaveSoleTraderMode()`.
     *
     * Closing comes before dropping the records, since the records hold the
     * only handles there are — closing after would leave the window on
     * screen with nothing tracking it, letting the next chip click open a
     * second popup over it. Every tracked window is closed here, not just the
     * undecided ones `closeAbandonedPopups()` acts on, since mode has already
     * left `sole_trader` by the time this runs.
     */
    abandonSoleTraderFlow: function () {
      controller.activePopupWatchers.forEach(function (watcher) {
        if (watcher.win.closed || typeof watcher.win.close !== "function") return;
        watcher.win.close();
      });
      controller.stopAllPopupWatchers();
    },

    /**
     * Close the panel and lock the captured fields, once a sole trader is
     * actually adopted. Split out of `setMode()` — see its comment — so
     * switching mode alone leaves the panel and its spinner alone; this is the
     * only moment there is nothing left to search for.
     *
     * The adopted name is painted into the company-name field the same way a
     * registry pick is, so an adopted sole trader reads as a company that was
     * searched and picked (TWO-40).
     */
    lockCapturedFields: function (companyId, companyName) {
      // An adoption can land with no panel bound — manual entry releases the
      // field and the Sole trader chip is not hidden there.
      companySearch.attach(Twoinc.getInstance());
      companySearch.closeCompanySearchDropdown();
      companySearch.setDisplayName(companyName);

      jQuery("#" + companySearch.searchCompanyBtnId).hide();
      twoincDomHelper.syncCompanyAffordanceSpacing();
      twoincCompanyCapture
        .nameField(companySearch.role)
        .add(twoincCompanyCapture.numberFieldSelector(companySearch.role))
        .prop("readonly", true);
    },

    /**
     * Click-to-reopen (TWO-40): once a sole trader is adopted, the
     * captured fields readonly-lock and the query row is suppressed, leaving
     * no way back to an ordinary company search except the "select a
     * different sole trader" link, which only leads back into the same
     * hosted signup. Clicking into a locked captured field instead reverts to
     * business mode and lands the buyer in the reopened dropdown, same as
     * `exitManualCompanyEntry()` does leaving manual entry. In tile placement the
     * lock lands on hidden `#company_name`, so the chips are the route back.
     *
     * Refused while `isDeciding()`, not the wider `isBusy()`: a captured
     * field only readonly-locks once `lockCapturedFields()` runs (deferred
     * for the whole autofill/popup wait), so reverting mode out from under
     * that wait would drop a completed signup, since the ACCEPTED handler
     * also gates on `mode === "sole_trader"`. Once adopted, refusing the
     * click just because the popup-close poll hasn't caught up would
     * reintroduce that bug for the length of the poll.
     */
    reopenSearch: function () {
      if (controller.mode !== "sole_trader" || controller.isDeciding()) return;
      controller.setMode("business");
      const helper = companySearch;
      // Reached from the captured fields in the ADDRESS area, which stay on
      // screen while the panel's own host — the payment tile — is collapsed.
      if (!helper.companySearchIsReachable()) return;
      if (!helper.openCompanySearchDropdown()) {
        helper.focusVisibleCompanyField(helper.companyFieldSelector());
      }
    },

    /**
     * Open the hosted signup popup, falling back to the panel over the popover
     * if the browser blocks the window. Re-entrancy-guarded (TWO-40): a second
     * activation while one is already opening is dropped, and an activation
     * while an already-open popup's outcome is undecided raises that popup
     * instead of opening a second one.
     *
     * @param {Object} [options]
     * @param {Element} [heldFocus] what held focus before a chip's mode switch rebuilt it
     */
    launchSignup: function (options, heldFocus) {
      if (controller.openingSignup) return;
      // One live undecided popup at a time. "Live" is load-bearing: a
      // hand-closed record stays undecided until its own poll notices, and a
      // relaunch is deliberately allowed to open alongside it — reading
      // "undecided" alone would mis-attribute an inbound ACCEPTED (see
      // `findPopupWatcher`). Scoped to each popup's own outcome rather than
      // `isDeciding()`, which would strand a chip click when no popup exists
      // and only a stale flight is outstanding.
      if (controller.signupConfirming) return;
      // Raised, not silently dropped: the popup that would answer this
      // activation is already on screen, and a refusal that does nothing at all
      // reads as a dead control to a buyer who cannot see it.
      if (controller.refocusOpenPopups()) return;
      controller.openingSignup = true;
      try {
        const win = controller.openPopup(options);
        if (win) {
          // Both callers passing `autoselect: false` — the "select a
          // different sole trader" link, and a re-click of the chip once
          // already adopted — are a genuinely new decision launched from a
          // stale-true `soleTraderAdopted`; see that flag's own comment.
          //
          // Incremented only once a popup has actually opened: a blocked
          // re-signup calls neither `watchPopupClose` nor the ACCEPTED
          // handler, so incrementing unconditionally would strand the count
          // above zero until an unrelated `setMode()` reset it.
          const isReconfirming = !!(options && options.autoselect === false);
          if (isReconfirming) {
            controller.soleTraderReconfirmingCount += 1;
          }
          controller.closeDropdownOnSettle = true;
          // Before the note hides, so a launch from its link records the link.
          controller.dropLaunchFocus(heldFocus);
          controller.parkLaunchFocus();
          controller.watchPopupClose(win, isReconfirming);
        }
        if (win) controller.removeSignupPanel();
        else controller.showSignupPanel(options);
      } finally {
        // Released once the synchronous open has returned, blocked or not —
        // held any longer and a blocked popup would lock the buyer out of
        // retrying from the panel's button.
        controller.openingSignup = false;
      }
    },

    /**
     * Keep the search dropdown's spinner up for as long as the signup popup
     * is open, and settle it the moment the buyer closes the window
     * (TWO-40). `window.closed` polling is the only signal a same-origin
     * opener has for "the popup went away", with no cooperation from the
     * popup and no event for it. If nothing was adopted by close time, hand
     * the checkout back to the mode its stored capture describes, clearing
     * nothing (TWO-26775).
     *
     * Reads `soleTraderAdopted`, not `#company_id`'s raw value, which can
     * hold an unrelated id from an earlier capture and would wrongly read as
     * "already adopted". Also skips the revert while `signupConfirming`:
     * the ACCEPTED handler's own `fetchCurrentBuyer()` can still be resolving
     * when this poll notices the window closed, and that handler is the sole
     * authority once a signup has completed.
     *
     * @param {Window} win the popup returned by `window.open`
     * @param {boolean} [isReconfirming] whether this popup was a re-signup —
     *   only decrement `soleTraderReconfirmingCount` for the popup that
     *   actually incremented it, so an unrelated popup's poll can't steal a
     *   decrement meant for a different, still-open re-signup.
     */
    watchPopupClose: function (win, isReconfirming) {
      controller.beginFlight();
      const watcher = { id: null, win: win, isReconfirming: !!isReconfirming, decided: false };
      watcher.id = setInterval(function () {
        if (!win.closed) return;
        controller.settleClosedPopup(watcher, false);
      }, 300);
      controller.activePopupWatchers.push(watcher);
    },

    /**
     * Everything one popup's window going away settles. Called by that
     * popup's own poll above, and — only on the mode-chip abandon path —
     * synchronously by `abandonPopupsForChipClick()`. Factored out so the
     * settle keeps one owner (TWO-40) for `flightDepth`,
     * `soleTraderReconfirmingCount` and `closeDropdownOnSettle`.
     *
     * @param {Object} watcher the record whose window has gone
     * @param {boolean} chipOwnsOutcome a mode-chip click is mid-gesture and
     *   owns the mode and dropdown from here
     */
    settleClosedPopup: function (watcher, chipOwnsOutcome) {
      controller.stopWatchingPopup(watcher.id);
      if (chipOwnsOutcome) {
        // Consumed, not honoured: the chip decides what happens to the
        // dropdown, and closing it here would destroy the button whose
        // `click` hasn't been dispatched yet.
        controller.closeDropdownOnSettle = false;
      }
      controller.settleFlight();
      if (watcher.isReconfirming && !watcher.decided) {
        // Abandoned without a decision — this settle owns the decrement. A
        // decided popup's decrement belongs to the ACCEPTED handler instead.
        controller.soleTraderReconfirmingCount = Math.max(
          0,
          controller.soleTraderReconfirmingCount - 1
        );
      }
      if (
        // Skipped on the chip path: `setMode`'s business branch destroys the
        // dropdown the chip lives in, and reverting here would make the
        // Registered company chip's own "already in business mode" no-op
        // swallow the click.
        !chipOwnsOutcome &&
        controller.mode === "sole_trader" &&
        !controller.soleTraderAdopted &&
        !controller.signupConfirming &&
        // The panel a refused relaunch left is the buyer's next step; it settles the mode itself.
        !controller.signupPanelIsUp() &&
        // A popup relaunched inside this poll's stale window owns the mode
        // now — reverting under it would drop its eventual ACCEPTED on the
        // `mode !== "sole_trader"` gate.
        //
        // "Still on screen" is the question, not "still undecided": a popup
        // whose ACCEPTED resolved to no buyer is decided yet still open, and
        // a retry inside it posts a second ACCEPTED a revert would drop on
        // that same gate.
        !controller.activePopupWatchers.some(function (other) {
          return !other.win.closed;
        })
      ) {
        controller.setMode("business");
      }
      // This popup's own outcome, not the global adoption state an earlier popup set: a re-signup
      // closed by hand decided nothing, so the launcher still owns the focus it gave up.
      controller.restoreLaunchFocus(chipOwnsOutcome || watcher.decided);
    },

    /** Give an abandoned launch's focus back — to the adopted launcher or the company field when the holder is gone. */
    restoreLaunchFocus: function (outcomeOwned) {
      if (controller.activePopupWatchers.length) return;
      // The flight's own park is not a place the buyer chose, so it is dropped here and the
      // rules below read the unplaced focus the launch actually left them.
      if (controller.parkedFocus && document.activeElement === controller.parkedFocus) {
        controller.parkedFocus.blur();
      }
      controller.parkedFocus = null;
      if (!controller.restoreOnSettle) return;
      controller.restoreOnSettle = false;
      const node = controller.refocusOnSettle;
      controller.refocusOnSettle = null;
      if (outcomeOwned || document.activeElement !== document.body) return;
      const panel = companySearch.panel;
      const field = panel && panel.getField && panel.getField()[0];
      if (node && node !== field && node.isConnected && companySearch.isOnScreen(jQuery(node))) {
        node.focus();
        return;
      }
      if (controller.soleTraderAdopted) {
        // The adopted state's own launcher, not the company field: the field's opener would reopen
        // the search popover over the adopted lock. Read rather than
        // getDifferentSoleTraderBtnNode(), which builds the link and re-anchors it.
        const $launcher = jQuery("#" + companySearch.differentSoleTraderBtnId);
        if ($launcher.length && companySearch.isOnScreen($launcher)) $launcher.trigger("focus");
        return;
      }
      // Through the panel, so the field's own opener stays off: focus coming back to the field
      // after an abandoned signup does not reopen the popover the settle just closed (TWO-26775).
      if (field && field.isConnected && companySearch.isOnScreen(jQuery(field))) {
        panel.restoreFieldFocus();
        return;
      }
      companySearch.focusVisibleCompanyField(companySearch.companyFieldSelector());
    },

    /** A window return re-fires focus on whatever holds it, so a launch leaves nothing holding it (TWO-25658). */
    dropLaunchFocus: function (heldFocus) {
      const isControl = function (node) {
        return !!node && node !== document.body && node !== document.documentElement;
      };
      controller.refocusOnSettle = null;
      controller.parkedFocus = null;
      const active = document.activeElement;
      controller.restoreOnSettle = isControl(active) || isControl(heldFocus);
      if (!isControl(active)) return;
      // A hidden node holds focus only in jsdom; a browser has already dropped it.
      if (companySearch.isOnScreen(jQuery(active))) controller.refocusOnSettle = active;
      // The popup taking the window's focus blurs this node in a browser anyway.
      active.blur();
    },

    /**
     * Put the focus the launch just dropped on the company field.
     *
     * The popover stays up until the flight settles, and around a document
     * focusing nothing it reaches no keystroke at all. Deferred a tick so the
     * launching click's own mode rebuild has settled, and skipped where focus
     * has landed somewhere the buyer put it.
     */
    parkLaunchFocus: function () {
      window.setTimeout(function () {
        // A flight already over owns its own focus: the settle reads where focus is.
        if (!controller.activePopupWatchers.length) return;
        const active = document.activeElement;
        if (active && active !== document.body && active !== document.documentElement) return;
        const panel = companySearch.panel;
        const field = panel && panel.getField && panel.getField()[0];
        if (!field || !field.isConnected) return;
        // Recorded before the focus, which the rules below see synchronously.
        controller.parkedFocus = field;
        // Through the panel, so the field's own opener and its pending focus-out close stay off.
        panel.restoreFieldFocus();
      }, 0);
    },

    /**
     * @returns {Element|null} this role's own popover
     *
     * The panel builds it as the field's SIBLING, and the field is what a host that morphs
     * its markup over the live DOM keeps — so this survives a re-render that deletes the
     * wrap, and a sibling scan cannot reach another role's the way a descendant search
     * under a container holding both can (TWO-25658).
     */
    ownPopover: function () {
      const field = jQuery(companySearch.companyFieldSelector())[0];
      if (!field) return null;
      return jQuery(field).siblings("." + companySearch.panelClass)[0] || null;
    },

    /** TWO-25658: (1) this role's Sole trader chip changes nothing; (2) anything else closes the popup, and ANOTHER role's Sole trader chip gets one of its own; (3) anything outside the popover closes that too. */
    bindFocusinListener: function () {
      if (controller.focusinHandler) return;
      controller.focusinHandler = function (event) {
        const target = event && event.target;
        if (target && target === controller.parkedFocus) return;
        if (
          !target ||
          typeof target.closest !== "function" ||
          target === document.body ||
          target === document.documentElement
        ) {
          return;
        }
        const popover = controller.ownPopover();
        const chip = target.closest("." + companySearch.modeChipClass);
        const isSoleTraderChip = !!chip && chip.getAttribute("data-two-chip") === "soletrader";
        if (isSoleTraderChip && popover && popover.contains(chip)) {
          // Only an activation moves the popup: Tabbing onto this chip is the buyer passing through, and it must leave the popup as they left it (TWO-25658).
          return;
        }
        // Another role's chip is a different control: this popup goes down and that chip gets one, its own click handler being the one place a launch is spelled out (TWO-25658).
        const relaunch = isSoleTraderChip && controller.abandonablePopups().length ? chip : null;
        if (controller.abandonablePopups().length) {
          controller.closeAbandonedPopups();
          // The popover is rule (3)'s call, not the settle poll's.
          controller.closeDropdownOnSettle = false;
        }
        // The field counts as inside: it is the popover's own trigger, and its focus opener would otherwise race rule (3) on event order.
        const field = jQuery(companySearch.companyFieldSelector())[0];
        if (target !== field && !(popover && popover.contains(target))) {
          // This whole handler runs BECAUSE focus landed on `target`; returning
          // it to the company field would take it straight back off (TWO-25658).
          companySearch.closeCompanySearchDropdown({ returnFocus: false });
        }
        // Last, so a focus the launch moves finds this controller's popups already closed and nothing left here to relaunch.
        if (relaunch && typeof relaunch.click === "function") relaunch.click();
      };
      document.addEventListener("focusin", controller.focusinHandler, true);
      // A press that moves no focus never reaches the rules above, yet the buyer has come back to the
      // checkout. Which presses those are is the browser's call, not the target's: page text, the
      // popover's own dead space, a control macOS Safari and Firefox do not focus on click, or one
      // inside a `tabindex="-1"` container. So the press is noted, and judged once its click has run
      // by whether focus actually moved (TWO-26775).
      controller.pressHandler = function (event) {
        const target = event && event.target;
        controller.pendingPress = null;
        // Only a primary-button press on content is a click: a right press opens the context menu,
        // and one on the page's own scrollbar or an element's scrollbar scrolls.
        if (
          !target ||
          typeof target.closest !== "function" ||
          event.button !== 0 ||
          controller.pressIsOnScrollbar(event)
        ) {
          return;
        }
        const popups = controller.abandonablePopups();
        if (!popups.length) return;
        // Rule (1): this role's own Sole trader chip raises the popup from its click.
        const chip = target.closest("." + companySearch.modeChipClass);
        const popover = controller.ownPopover();
        if (
          chip &&
          chip.getAttribute("data-two-chip") === "soletrader" &&
          popover &&
          popover.contains(chip)
        )
          return;
        controller.pendingPress = { target: target, focus: document.activeElement, popups: popups };
      };
      controller.releaseHandler = function () {
        const press = controller.pendingPress;
        if (!press) return;
        controller.pendingPress = null;
        // After the click, which the browser dispatches in the same task as this release.
        window.setTimeout(function () {
          controller.settlePress(press);
        }, 0);
      };
      document.addEventListener("mousedown", controller.pressHandler, true);
      document.addEventListener("mouseup", controller.releaseHandler, true);
    },

    /**
     * A press on a native scrollbar lands outside the target's client box. For the page's own
     * scrollbar (target `html`) that box is the viewport, measured in client coordinates because
     * `html`'s offsets are page-relative (TWO-26775).
     *
     * @param {MouseEvent} event the mousedown
     * @returns {boolean}
     */
    pressIsOnScrollbar: function (event) {
      const target = event.target;
      const width = target.clientWidth;
      const height = target.clientHeight;
      if (!width && !height) return false;
      if (target === document.documentElement) {
        return event.clientX >= width || event.clientY >= height;
      }
      return event.offsetX >= width || event.offsetY >= height;
    },

    /**
     * Judge a press once its click has run. Focus that moved to another element was the
     * `focusin` rules' to judge. A press that moved none closes the popups that were up when it
     * began, and the popover too unless the press was inside it (TWO-26775).
     *
     * @param {{target: Element, focus: Element|null, popups: Array}} press noted by the press handler
     */
    settlePress: function (press) {
      const active = document.activeElement;
      const moved =
        active !== press.focus &&
        !!active &&
        active !== document.body &&
        active !== document.documentElement;
      if (moved) return;
      const left = press.popups.filter(function (watcher) {
        return !watcher.decided && !watcher.win.closed;
      });
      if (!left.length) return;
      left.forEach(function (watcher) {
        if (typeof watcher.win.close === "function") watcher.win.close();
      });
      // The popover is this rule's call, not the settle poll's.
      controller.closeDropdownOnSettle = false;
      const popover = controller.ownPopover();
      // The field counts as inside, as in the rules above.
      const field = jQuery(companySearch.companyFieldSelector())[0];
      if (press.target !== field && !(popover && popover.contains(press.target))) {
        companySearch.closeCompanySearchDropdown({ returnFocus: false });
      }
    },

    /** Test seam / teardown: drop the focus listeners. */
    unbindFocusinListener: function () {
      if (!controller.focusinHandler) return;
      document.removeEventListener("focusin", controller.focusinHandler, true);
      document.removeEventListener("mousedown", controller.pressHandler, true);
      document.removeEventListener("mouseup", controller.releaseHandler, true);
      controller.focusinHandler = null;
      controller.pressHandler = null;
      controller.releaseHandler = null;
      controller.pendingPress = null;
      controller.parkedFocus = null;
    },

    /**
     * Close every signup popup whose outcome is still open, and nothing else.
     * `window.close()` on a handle this page's own `window.open()` returned
     * is permitted regardless of origin, so this can be a real close.
     *
     * Closing the window is the whole action — spinner, mode revert and
     * dropdown close happen exactly as for a popup closed by hand:
     * `watchPopupClose`'s poll sees `.closed` within its next 300ms tick and
     * runs its own terminal branch, keeping one owner for the settle
     * (TWO-40).
     *
     * Decided popups are left alone: a popup whose ACCEPTED resolved to no
     * buyer is decided yet still on screen, and the buyer's retry inside it
     * posts a second ACCEPTED — closing it would take the retry with it.
     *
     * The `focusin` path's own closer — see `bindFocusinListener`.
     */
    closeAbandonedPopups: function () {
      controller.abandonablePopups().forEach(function (watcher) {
        if (typeof watcher.win.close !== "function") return;
        watcher.win.close();
      });
    },

    /**
     * Abandon the signup popups because the buyer chose a mode chip other than
     * Sole trader. Same close as `closeAbandonedPopups`, but drains each
     * popup's settle synchronously rather than leaving it to the 300ms poll, so
     * whatever runs next sees no outstanding flight or live popup. Safe to drain
     * early only because `chipOwnsOutcome` holds back the steps that touch the
     * dropdown — see `settleClosedPopup`.
     *
     * A popup already closed but not yet noticed by its poll is drained too,
     * or the chip's own `isDeciding()` guard refuses the click that follows.
     */
    abandonPopupsForChipClick: function () {
      controller.activePopupWatchers
        .filter(function (watcher) {
          return !watcher.decided;
        })
        .forEach(function (watcher) {
          if (!watcher.win.closed && typeof watcher.win.close === "function") watcher.win.close();
          controller.settleClosedPopup(watcher, true);
        });
    },

    /**
     * Bring the still-undecided signup popups back to the front. `focus()`
     * on a window handle needs no cooperation from the hosted flow however
     * cross-origin it is.
     *
     * @returns {boolean} whether there was a popup to raise
     */
    refocusOpenPopups: function () {
      const abandonable = controller.abandonablePopups();
      abandonable.forEach(function (watcher) {
        if (typeof watcher.win.focus === "function") watcher.win.focus();
      });
      return abandonable.length > 0;
    },

    /**
     * The popups a refocus is entitled to act on: still undecided, and their
     * window still there.
     *
     * Decided popups are excluded: a popup whose ACCEPTED resolved to no
     * buyer is decided yet still on screen, and a retry inside it posts a
     * second ACCEPTED — closing that window would take the retry with it.
     *
     * @returns {Array} a snapshot, safe to iterate while records are removed
     */
    abandonablePopups: function () {
      return controller.activePopupWatchers.filter(function (watcher) {
        return !watcher.decided && !watcher.win.closed;
      });
    },

    /** Stop one popup-close poll (its own terminal branch, or a test tearing
     * down early) without touching any other outstanding one.
     * @param {number} id the interval id returned by `watchPopupClose`
     * @returns {void}
     */
    stopWatchingPopup: function (id) {
      clearInterval(id);
      controller.activePopupWatchers = controller.activePopupWatchers.filter(function (existing) {
        return existing.id !== id;
      });
    },

    /**
     * The watcher record an inbound hosted-signup message belongs to.
     *
     * `event.source` is the authoritative answer — a WindowProxy stays
     * reference-comparable across origins. An exact match wins even when
     * already `decided`, so a replayed ACCEPTED resolves to the popup it
     * came from rather than stealing a different, still-undecided popup's
     * identity.
     *
     * The fallbacks cover a popup that closes in the same turn it posts,
     * which can arrive with `source` already null. Both scan newest first: a
     * forward scan can return a stale hand-closed record ahead of the live
     * popup that actually sent the message, marking the wrong one decided.
     *
     * An unmatched non-null `source` deliberately falls back too, rather
     * than refusing to pair: mis-marking a record in an unattributable
     * replay is cheaper than stranding `soleTraderReconfirmingCount` on any
     * browser whose `source` is not reference-equal to what `window.open`
     * returned.
     *
     * @param {Window|null} [source] the message's `event.source`
     * @returns {Object|undefined} the record, if the message can be attributed
     */
    findPopupWatcher: function (source) {
      const watchers = controller.activePopupWatchers;
      if (source) {
        const exact = watchers.find(function (candidate) {
          return candidate.win === source;
        });
        if (exact) {
          return exact;
        }
      }
      for (let i = watchers.length - 1; i >= 0; i -= 1) {
        if (!watchers[i].decided && !watchers[i].win.closed) {
          return watchers[i];
        }
      }
      for (let i = watchers.length - 1; i >= 0; i -= 1) {
        if (!watchers[i].decided) {
          return watchers[i];
        }
      }
      return undefined;
    },

    /** Test seam: stop every outstanding popup-close poll and settle the
     * flight each was holding, so a test file leaves nothing running past it.
     * @returns {void}
     */
    stopAllPopupWatchers: function () {
      controller.activePopupWatchers.forEach(function (watcher) {
        clearInterval(watcher.id);
        controller.settleFlight();
      });
      controller.activePopupWatchers = [];
    },

    /**
     * Adopt an enrolled sole trader's company onto the checkout.
     *
     * Goes through the ONE capture write path (TWO-40), which owns the posted
     * fields, the instance record, the pairing tag and the provenance markers.
     * A `TWO:`-prefixed identifier takes exactly the same path as any registry
     * number — no branch here, none downstream. The only place it is treated
     * specially is display, and that is `formatCompanyNumber`'s job.
     *
     * @param {string} companyId
     * @param {string} companyName
     * @param {Object} [buyer] the autofill buyer, when one was resolved; its
     *   address and phone number are written too (TWO-40)
     * @returns {void}
     */
    setCompany: function (companyId, companyName, buyer) {
      if (companyId && controller.mode === "sole_trader") {
        // The moment there is actually a sole trader captured — not just a
        // mode switch (TWO-40) — is the moment there is nothing left to
        // search for. Locking here, not on every switch into sole-trader
        // mode, is what lets the dropdown+spinner survive the autofill/popup
        // round trip.
        // Read by `watchPopupClose()` in place of `#company_id`'s raw value. Set before the lock,
        // whose popover close would otherwise read an unadopted detour and revert it.
        controller.soleTraderAdopted = true;
        controller.lockCapturedFields(companyId, companyName);
      }
      twoincCompanyCapture.write(companyName, companyId, { role: companySearch.role });
      // The visible field too, when this is the clearing call setMode("business")
      // makes: without it a company picked before the sole-trader detour stays
      // painted after being cleared from both posted fields (TWO-25288).
      if (!companyName) {
        companySearch.setDisplayName("");
      }
      const instance = Twoinc.getInstance();
      // The buyer's address, written regardless of the merchant's
      // address-lookup switch (TWO-40): that switch legitimately gates an
      // ordinary company-search pick's address write in configurations that
      // have nothing to do with sole-trader signup, but a buyer who just
      // enrolled must still have their address land. Explicit bypass rather
      // than making the switch context-aware.
      if (companyId && buyer) {
        instance.writeSoleTraderAddress(buyer, companySearch.role);
      }
      // Re-evaluate which company fields are shown, after the write above
      // (TWO-25326): `#company_id`'s visibility depends on the value it
      // now holds. Every route into sole-trader capture toggles the fields
      // before the autofill lands, so without this the minted `TWO:…`
      // identifier lands in a field made visible on the strength of being
      // empty, and stays on screen until an unrelated toggle happens.
      twoincDomHelper.toggleBusinessFields();
      // Explicit rather than DOM-read: this function is the authority on what
      // was just captured, so the summary should not depend on write order
      // (TWO-25288).
      companySearch.renderCompanySummary(companyName, companyId);
      controller.syncDifferentSoleTraderLink();
      if (companyId) {
        instance.getApproval();
      }
    },

    /**
     * Adopt an autofill buyer under the sole-trader write rules (TWO-26775):
     * the number always, the name only when the buyer carries one (a blank
     * keeps the name already on the form), and the address and phone by
     * `writeSoleTraderAddress()`. A buyer with no number is refused whole,
     * writing nothing, so it cannot leave a name with no number behind.
     *
     * @param {Object|boolean|null} buyer
     * @returns {boolean} whether a sole trader was adopted
     */
    adoptBuyer: function (buyer) {
      if (!buyer || typeof buyer !== "object") return false;
      const number = twoincUtilHelper.blankToEmpty(buyer.organization_number).trim();
      if (!number) return false;
      const name =
        twoincUtilHelper.blankToEmpty(buyer.company_name).trim() || companySearch.getCompanyName();
      controller.setCompany(number, name, buyer);
      controller.removeSignupPanel();
      return true;
    },

    /**
     * Whether a prefetched buyer is registered under the email the checkout
     * holds, compared trimmed and case-blind. A blank on either side is no
     * match.
     *
     * @param {Object|boolean|null} buyer
     * @returns {boolean}
     */
    buyerMatchesCheckout: function (buyer) {
      if (!buyer || typeof buyer !== "object") return false;
      const entered = twoincUtilHelper
        .blankToEmpty(twoincAddressRoles.value(twoincAddressRoles.invoice(), "email"))
        .trim()
        .toLowerCase();
      const own = twoincUtilHelper.blankToEmpty(buyer.email).trim().toLowerCase();
      return entered !== "" && own === entered;
    },

    /**
     * Mint the delegation + autofill tokens. Invokes cb(true) once tokens are
     * available (also binding the signup postMessage listener), cb(false) on
     * any failure. Tokens are short-lived, so `scheduleTokenRefresh()` re-mints.
     */
    fetchTokens: function (cb) {
      const cfg = controller.config();
      if (!cfg.tokens_url) {
        if (cb) cb(false);
        return;
      }
      if (Date.now() < controller.tokenMintBackoffUntil) {
        if (cb) cb(false);
        return;
      }
      const country = controller.currentCountry();
      // The backend needs a country to build the mint under, even though
      // the resulting tokens are not scoped to it.
      if (!country) {
        if (cb) cb(false);
        return;
      }
      jQuery
        .post(cfg.tokens_url, { csrf_token: cfg.csrf_token, country: country })
        .done(function (response) {
          if (response && response.success && response.data && response.data.autofill_token) {
            controller.tokens = response.data;
            controller.bindPopupMessageListener();
            controller.bindFocusinListener();
            controller.scheduleTokenRefresh();
            if (cb) cb(true);
          } else {
            if (cb) cb(false);
          }
        })
        .fail(function (jqXHR) {
          if (jqXHR && jqXHR.status === 429) {
            controller.tokenMintBackoffUntil = Date.now() + twoincUtilHelper.retryAfterMs(jqXHR);
          }
          if (cb) cb(false);
        });
    },

    /** Live id from `scheduleTokenRefresh`, so `stopTokenRefresh` (and tests) can clear it. */
    tokenRefreshIntervalId: null,

    /**
     * Keep the delegation/autofill tokens alive across a long checkout
     * (TWO-40). A buyer who sits on checkout past their expiry would
     * otherwise find autofill and the signup popup broken on a stale token
     * the next time either needs one — including via "select a different
     * sole trader", which reads `tokens` long after adoption.
     *
     * Started once, from the first successful mint, not eagerly on page
     * load: a buyer who never touches the sole-trader flow never mints a
     * token and has nothing to refresh.
     *
     * @returns {void}
     */
    scheduleTokenRefresh: function () {
      if (controller.tokenRefreshIntervalId) return;
      controller.tokenRefreshIntervalId = setInterval(controller.refreshTokens, 30 * 60 * 1000);
      window.addEventListener("pagehide", controller.handlePageHide);
    },

    /**
     * The 30-minute refresh tick. Skipped, silently, while the signup popup is
     * outstanding — `isBusy()` is the same guard the other paths use, and that
     * flight's own settle leaves `tokens` fresh regardless. A failed re-mint
     * (network error, expired session) is left for the next scheduled tick,
     * same tolerance `fetchTokens` itself already has for its callers.
     *
     * Deliberately does NOT also call `beginFlight()`/`settleFlight()` itself
     * — holding the flag for a background round trip nobody asked for would
     * only over-block the Business chip, `reopenSearch()` and click-to-reopen.
     *
     * @returns {void}
     */
    refreshTokens: function () {
      if (controller.isBusy()) return;
      controller.fetchTokens(function () {});
    },

    /**
     * `pagehide` fires on a bfcache-eligible navigation too, where the page is
     * only frozen and JS timer state (including this interval) survives the
     * freeze/resume untouched. Tearing the interval down on that path would
     * leave a buyer restored from bfcache with a dead refresh loop for the
     * rest of the session, so only a real unload (`event.persisted` false)
     * stops it.
     *
     * @param {PageTransitionEvent} [event]
     * @returns {void}
     */
    handlePageHide: function (event) {
      if (event && event.persisted) return;
      controller.stopTokenRefresh();
    },

    /**
     * @returns {void}
     */
    stopTokenRefresh: function () {
      clearInterval(controller.tokenRefreshIntervalId);
      controller.tokenRefreshIntervalId = null;
      window.removeEventListener("pagehide", controller.handlePageHide);
    },

    /** How long a buyer lookup may stay unanswered before it counts as failed. */
    BUYER_LOOKUP_TIMEOUT_MS: 15000,

    /**
     * Read the buyer on the Two cookie. Invokes cb(buyer) with the buyer
     * details, or cb(null) when none exist (404). No UI side effects — the
     * caller decides what to do with the result.
     *
     * A request that produced no answer, including one still unanswered after
     * `BUYER_LOOKUP_TIMEOUT_MS`, invokes cb(null, true, response): a
     * distinction that only matters to a caller which holds the answer.
     */
    fetchCurrentBuyer: function (cb) {
      if (!controller.tokens) {
        cb(null);
        return;
      }
      // The one call no server hop can make (its subject is the API-domain cookie the hosted signup set).
      const headers = { "two-delegated-authority-token": controller.tokens.autofill_token };
      const customHeaders = controller.tokens.custom_headers;
      if (customHeaders) {
        Object.keys(customHeaders).forEach(function (name) {
          headers[name] = customHeaders[name];
        });
      }
      // make_request() attaches client/client_v server-side; this is the one
      // call with no server hop to attach them from.
      const query = new URLSearchParams(window.twoinc.api_client_params || {}).toString();
      let refused = null;
      // Answered once, whichever comes first: the response or the timeout. A
      // lookup that never answers would otherwise hold the ACCEPTED flight, and
      // with it Sole trader mode, for the life of the page (TWO-26775).
      let answered = false;
      const abort = typeof AbortController === "function" ? new AbortController() : null;
      const answer = function (buyer, failed, response) {
        if (answered) return;
        answered = true;
        clearTimeout(timer);
        cb(buyer, failed, response);
      };
      const timer = setTimeout(function () {
        if (abort) abort.abort();
        answer(null, true, null);
      }, controller.BUYER_LOOKUP_TIMEOUT_MS);
      fetch(
        window.twoinc.twoinc_checkout_host +
          "/autofill/v1/buyer/current" +
          (query ? "?" + query : ""),
        {
          credentials: "include",
          headers: headers,
          signal: abort ? abort.signal : undefined
        }
      )
        .then(function (response) {
          if (response.ok) return response.json();
          // Every non-2xx path must still drain the body. Abandoning an unread
          // response leaves the request in flight as far as the browser is
          // concerned, so the in-flight request count never returns to zero and
          // anything waiting on network-idle (tooling, analytics, some themes)
          // hangs.
          return response.text().then(function () {
            if (response.status === 404) return null;
            refused = response;
            throw new Error("autofill/v1/buyer/current failed");
          });
        })
        .then(
          function (json) {
            answer(json || null);
          },
          // Paired with the success handler rather than chained after it, so
          // a throw from the callback itself cannot re-enter it as a failure.
          function () {
            answer(null, true, refused);
          }
        );
    },

    /**
     * Open the hosted sole-trader signup in a real popup window (TWO-40).
     *
     * `window.open()`, not an iframe-in-overlay: the signup/OTP flow depends
     * on a third party that only works in a real popup window. An
     * async-delayed `window.open()` is refused outright by WebKit, so neither
     * the token mint nor the autofill lookup is in this path — `render()`
     * resolves both up front and every caller reaches here inside the click's
     * own gesture. The panel over the popover is the fallback for a refusal.
     *
     * Brand overlays need nothing added here: a branded deployment resolves
     * this URL's host from the brand registry's own URL template (see
     * WC_Twoinc_Helper::get_environment_host and the brand's
     * `checkout_url_template`). A `?brand=`/`?brandVersion=` query-string
     * form also exists, but is a development-loop affordance, not the
     * mechanism to build on.
     *
     * @param {Object} [options]
     * @param {boolean} [options.autoselect] when false, appended to the URL so
     *   the hosted flow offers a choice rather than adopting a known
     *   registration silently
     * @returns {Window|null}
     */
    openPopup: function (options) {
      if (!controller.tokens) {
        return null;
      }
      const opts = options || {};
      const invoice = twoincAddressRoles.invoice();
      const read = function (name) {
        return twoincAddressRoles.value(invoice, name);
      };
      const prefill = {
        email: read("email"),
        first_name: read("first_name"),
        last_name: read("last_name"),
        company_name: companySearch.getCompanyName(),
        phone_number: read("phone"),
        billing_address: {
          street: read("address_1"),
          postal_code: read("postcode"),
          city: read("city"),
          region: read("state"),
          country_code: controller.currentCountry()
        }
      };
      let url =
        controller.tokens.signup_url +
        "?businessToken=" +
        encodeURIComponent(controller.tokens.delegation_token) +
        "&autofillToken=" +
        encodeURIComponent(controller.tokens.autofill_token) +
        "&autofillData=" +
        encodeURIComponent(btoa(unescape(encodeURIComponent(JSON.stringify(prefill)))));
      // PDEV-4669: same live, registry-vetted country as `prefill` above —
      // not tokens.country, which is mint-time and now stale (TWO-40).
      const country = prefill.billing_address.country_code;
      if (country) url += "&country=" + encodeURIComponent(country);
      // Wired through unconditionally when asked for, with no branching on what
      // the hosted flow does with it — that is the flow's business, not this
      // plugin's.
      if (opts.autoselect === false) url += "&autoselect=false";
      // 700 wide, not narrower: the hosted signup's own layout clips below that.
      return window.open(
        url,
        "_blank",
        "location=yes,resizable=yes,scrollbars=yes,status=yes,height=805,width=700"
      );
    },

    /**
     * The hosted signup posts 'ACCEPTED' back to the opener when the buyer
     * completes registration; re-read the buyer (it now owns the entered
     * email) and apply the result — autofilling and keeping Sole trader.
     */
    bindPopupMessageListener: function () {
      if (controller.messageListenerBound) {
        return;
      }
      controller.messageListenerBound = true;
      // Kept on the module so it can be unbound again. A `window` listener
      // outlives everything else this module owns, so without a handle on it
      // there is no way to take one down — which matters to any harness that
      // re-evaluates this file against the same window.
      controller.messageHandler = function (event) {
        if (controller.mode !== "sole_trader" || !controller.tokens) {
          return;
        }
        const signupOrigin = new URL(controller.tokens.signup_url).origin;
        if (event.origin !== signupOrigin) {
          return;
        }
        if (event.data === "ACCEPTED") {
          // Attribute the message to the popup that sent it — see
          // `findPopupWatcher`. Marked decided at receipt so its close poll
          // must not treat it as abandoned or spend its reconfirming
          // decrement (that belongs to this handler's callback below).
          const watcher = controller.findPopupWatcher(event.source);
          // A replayed ACCEPTED resolves to its own, already-decided popup;
          // only the receipt that actually settles a popup may spend its
          // decrement below.
          const newlyDecided = !!watcher && !watcher.decided;
          if (watcher) {
            watcher.decided = true;
          }
          controller.beginFlight();
          // Held for the duration of this fetch: the popup can close the
          // instant "ACCEPTED" is posted, well before this resolves and
          // writes `#company_id` — `watchPopupClose()`'s own poll checks
          // this before deciding the buyer abandoned signup with nothing
          // captured.
          controller.signupConfirming = true;
          controller.fetchCurrentBuyer(function (buyer, failed) {
            // Authenticated path (TWO-40): the server has just told this
            // browser who the buyer is, so the email they authenticated with
            // is the answer, full stop. Re-checking it against the
            // checkout's own contact field is a confirmed bug: a buyer who
            // signs up under a different address completes OTP, the stale
            // email match disagrees with the server, and the same popup
            // reopens forever.
            controller.signupConfirming = false;
            let adopted = false;
            try {
              // Decremented here rather than only on popup close so a
              // resolved re-signup un-blocks the Business
              // chip/`reopenSearch()` immediately, not after another 300ms
              // poll cycle. `newlyDecided` covers a late or replayed
              // ACCEPTED, which must not spend a second decrement against
              // one increment.
              if (newlyDecided && watcher.isReconfirming) {
                controller.soleTraderReconfirmingCount = Math.max(
                  0,
                  controller.soleTraderReconfirmingCount - 1
                );
              }
              // A signup replaces the cookie's buyer.
              if (buyer) controller.holdAutofill(buyer);
              adopted = controller.adoptBuyer(buyer);
              if (!adopted && !failed) {
                // Signed up, yet nobody to adopt: the signup is offered again
                // (TWO-26775). Outside any gesture, so a browser that refuses
                // the window gets the panel's button instead, which is one.
                // The flight below is still held, so the popover it covers
                // stays open.
                controller.launchSignup();
              } else if (!adopted) {
                controller.showError();
              }
            } finally {
              // In a `finally`, and after the capture above has landed: a
              // throw from the writes would otherwise hold `flightDepth`
              // above zero for the life of the page, leaving `isBusy()` true
              // and every exit from sole-trader mode refused.
              controller.settleFlight();
              // A lookup that answered nothing usable after its popup already
              // closed has no close left to settle the mode on, so it is
              // settled here: nothing may stay in Sole trader mode on stale
              // state (TWO-26775).
              if (!adopted) controller.settleUnadopted();
            }
          });
        } else {
          controller.showError();
        }
      };
      window.addEventListener("message", controller.messageHandler);
    },

    /** Test seam: take the hosted-signup listener back off the window. */
    unbindPopupMessageListener: function () {
      if (!controller.messageHandler) return;
      window.removeEventListener("message", controller.messageHandler);
      controller.messageHandler = null;
      controller.messageListenerBound = false;
    },

    showError: function () {
      const cfg = controller.config();
      const $container = jQuery("." + companySearch.soleTraderNoteSlotClass);
      if (!cfg.text || !cfg.text.error || $container.length === 0) {
        return;
      }
      let $error = $container.find(".twoinc-sole-trader-toggle__error");
      if ($error.length === 0) {
        $error = jQuery("<span>", { class: "twoinc-sole-trader-toggle__error" });
        $container.append($error);
      }
      $error.text(cfg.text.error);
    }
  };
  return controller;
}

class Twoinc {
  constructor() {
    if (instance) {
      throw "Twoinc is a singleton";
    }
    instance = this;

    this.isInitialized = false;
    this.isTwoincApproved = null;
    // Registry-address state per address ROLE, never shared between them
    // — the two address forms are independent, so a capture
    // on one must not supersede the other's in-flight lookup nor decide
    // whether the other's address is the plugin's to clear. See
    // `addressStateFor()`.
    this.addressState = {};
    /** Timer that retires the busy-retry box a refused lookup painted. */
    this.addressLookupNoticeTimer = null;
    this.orderIntentCheck = {
      interval: null,
      pendingCheck: false,
      // Monotonic supersession counter for the order-intent request, same
      // idiom as the address lookup's own counter. Bumped when a request is issued
      // and by every abandon, so a response is only allowed to act if it
      // is still the newest question asked. Without it: two checks can
      // overlap and arrive in reverse order, letting an older verdict win
      // over a company/cart the buyer already moved on from; or a
      // response can arrive after the check was abandoned by a Place
      // Order click, painting a verdict onto a checkout already mid-submit.
      seq: 0,
      // The seq of the request currently in flight, or null. This is the
      // only record that a check is running between the interval being
      // disarmed and the response arriving, so abandonOrderIntentCheck()
      // has to consult it.
      inFlightSeq: null,
      // The jqXHR of the request in flight, so a superseded one can be
      // dropped instead of left to run. Without this, rapid edits stacked
      // one POST per second against a 30s timeout — up to thirty
      // outstanding requests, all but the last already unwanted.
      inFlightXhr: null,
      // The timer that waits out a WooCommerce checkout re-render before
      // painting a verdict. Held here rather than in a local, so that
      // abandonOrderIntentCheck() can cancel it: it used to be unreachable, and
      // an orphan copy of it would paint a verdict onto a tile that had already
      // been reset — after Place Order, on a checkout mid-submit.
      renderInterval: null,
      // Backoff after a 429: `updated_checkout` re-arms a check per keystroke,
      // so one refusal otherwise becomes a request per second all window.
      rateLimitedUntil: 0,
      /** Timer from `scheduleRateLimitRetry`, so it can be cancelled and cleared. */
      rateLimitRetryTimer: null
    };
    this.orderIntentLog = {};
    this.customerCompany = {
      company_name: null,
      country_prefix: null,
      organization_number: null
    };
    this.customerRepresentative = {
      email: null,
      first_name: null,
      last_name: null,
      phone_number: null
    };
  }

  /**
   * Bind the company-search panel to whichever company-name field is current.
   *
   * The mode gate only keeps the bootstrap and its retry off a field manual
   * entry has released; `syncCompanySearchTileLocation()` re-binds sole trader.
   * Gated per role, not on billing's mode: capture mode is independent per
   * address, so billing sitting in manual entry must not keep the shipping
   * control unmounted (TWO-40).
   */
  enableCompanySearch() {
    twoincCompanySearchControls.forEach((control) => {
      if (twoincCompanyCapture.modeFor(control.role) !== "search") return;
      control.attach(this);
    });
  }

  /**
   * Initialize Twoinc code
   */
  initialize(loadSavedInputs) {
    const self = this;

    if (this.isInitialized) {
      return;
    }
    const $body = jQuery(document.body);

    // Stop if not the checkout page
    if (jQuery("#order_review").length === 0) return;

    // Set up the business fields when the gateway is visible — or when
    // company search should serve other payment methods while this
    // gateway is gated away. (Note isTwoincVisible() is also true when
    // the gateway <li> is absent entirely — .css() on an empty set — so
    // the second clause guards intent, not today's behaviour: it must
    // survive any future tightening of isTwoincVisible.)
    if (
      twoincDomHelper.isTwoincVisible() ||
      // Admin's address-area preference, not the buyer-driven capture mode —
      // see the comment on the equivalent check in toggleBusinessFields
      // (TWO-25326). No longer ANDed with a separate "for other payment
      // methods" toggle (removed, TWO-25326 — that setting is now just this
      // same checkbox, so the AND collapsed to a no-op).
      window.twoinc.company_search_location === "address_area"
    ) {
      // Toggle the business fields
      twoincDomHelper.toggleBusinessFields();

      // Move the fields to correct positions
      twoincDomHelper.positionFields();
    }

    // Enable company search, then again on a delay to catch a billing
    // fragment that WooCommerce had not rendered yet when initialize()
    // ran.
    //
    // Wrapped rather than passed by reference (TWO-25337): `setTimeout`
    // invokes a bare method reference with the global as its receiver, so
    // `this` inside enableCompanySearch would be `window`.
    this.enableCompanySearch();
    setTimeout(function () {
      self.enableCompanySearch();
    }, 800);

    // Disable or enable actions based on the account type
    $body.on("updated_checkout", Twoinc.getInstance().onUpdatedCheckout);

    // A payment-method switch must re-DECIDE company-field visibility, not
    // just relocate whatever is already there (TWO-25326 bugfix,
    // live-verified: the search control never appeared in the payment tile at
    // all). `onUpdatedCheckout()` below only calls
    // `syncCompanySearchTileLocation()` — it never revisits which field
    // `toggleBusinessFields()` decided to show, so a buyer who starts on a
    // DIFFERENT gateway (the ordinary case: WooCommerce checks the first
    // available gateway by default) and switches TO this one saw an empty
    // tile: `#billing_company_display_field`'s hidden/visible decision was
    // made once, at page load, while some other gateway was selected — the
    // "other payment methods" branch of `toggleBusinessFields()`, gated on
    // `enable_company_search_for_others` — and nothing re-ran that decision
    // on the switch. `syncCompanySearchTileLocation()`'s own "unhide only if
    // a VISIBLE child moved in" guard (see its doc comment) then correctly
    // kept the slot hidden around a still-hidden field, which is the exact
    // symptom reported live.
    //
    // The `change` listener `onUpdatedCheckout()` itself re-registers on
    // every `updated_checkout` (below) cannot be relied on for this: it is
    // bound too late to catch the FIRST payment-method switch of a session,
    // since nothing forces `updated_checkout` to have fired even once before
    // a buyer picks a payment method, and — unbound with no matching `.off`
    // — it accumulates a duplicate on every cycle besides. Namespaced and
    // delegated here instead, alongside this function's other one-time
    // bindings, so it exists before the buyer's first click and never
    // duplicates across repeated `initialize()` calls (guarded by
    // `isInitialized` above, same as every other binding in this function).
    $body
      .off("change.twoincPaymentMethod", 'input[name="payment_method"]')
      .on("change.twoincPaymentMethod", 'input[name="payment_method"]', function () {
        twoincDomHelper.toggleBusinessFields();
      });

    // Bound on the form itself, not delegated: `checkout_place_order` is fired
    // with `triggerHandler`, which does not bubble.
    jQuery("form.checkout")
      .off("checkout_place_order.twoincTerms")
      .on("checkout_place_order.twoincTerms", function () {
        if (!twoincDomHelper.isTwoincSelected()) return;
        return twoincTermsConsent.validate() === null;
      });

    $body.on("change", 'input[name="' + twoincTermsConsent.FIELD + '"]', function () {
      twoincTermsConsent.remember();
      twoincTermsConsent.showError(false);
    });

    // Handle the representative inputs blur event
    $body.on(
      "blur",
      "#billing_first_name, #billing_last_name, #billing_email, #billing_phone",
      self.onRepresentativeInputBlur
    );

    // Handle the representative inputs blur event
    $body.on("blur", "#company_id, #billing_company_display", self.onCompanyManualInputBlur);

    // Handle the company inputs change event Wrapped, not passed by reference.
    // Bound directly, jQuery hands the handler its Event object as the `action`
    // argument — which happened to degenerate to the blanket hide, because no
    // action name matches an Event, so it did the right thing by accident and
    // would break the moment togglePaySubtitleDesc grew a truthy-action branch.
    $body.on("change", "#billing_company", function () {
      if (!twoincCompanyCapture.isNameField(this)) return;
      Twoinc.getInstance().customerCompany.company_name = twoincSelectWooHelper.getCompanyName();
      if (twoincSoleTraderLaunching()) return;
      twoincSelectWooHelper.renderCompanySummary();
      // Verdicts only — same mid-request blanking as the picker's own handler.
      twoincDomHelper.clearIntentVerdicts();
    });

    // Retype guard (TWO-40): a company name the buyer edits away from the
    // organisation number it was captured under takes that number with it.
    // Bound on `input` as well as `change` so the stale number is gone before
    // the buyer can reach Place Order without ever blurring the field.
    //
    // Only ever fires for a real buyer edit: every plugin write to THIS field
    // goes through `.val()`, which dispatches nothing.
    //
    // In tile placement `#billing_company` is an address line, not the capture.
    $body
      .off("input.twoincCompanyPairing change.twoincCompanyPairing", "#billing_company")
      .on(
        "input.twoincCompanyPairing change.twoincCompanyPairing",
        "#billing_company",
        function () {
          if (!twoincCompanyCapture.isNameField(this)) return;
          twoincCompanyCapture.guardCompanyRetype();
        }
      );

    // Handle the country inputs change event. The tracker behind it is seeded
    // at the END of this function, not here — see the comment there.
    $body.on("change", "#billing_country", self.onCountryInputChange);

    // Shipping's own retype guard / country-change / click-to-reopen (TWO-40,
    // complete instance parity) — same three bindings as billing's above,
    // scoped to the delivery role and its own controller.
    $body
      .off(
        "input.twoincShippingCompanyPairing change.twoincShippingCompanyPairing",
        "#shipping_company"
      )
      .on(
        "input.twoincShippingCompanyPairing change.twoincShippingCompanyPairing",
        "#shipping_company",
        function () {
          if (!twoincCompanyCapture.isNameField(this, twoincAddressRoles.delivery())) return;
          twoincCompanyCapture.guardCompanyRetype(twoincAddressRoles.delivery());
        }
      );

    $body.on("change", "#shipping_country", self.onShippingCountryInputChange);

    $body.on("click", "#shipping_company, #shipping_company_id", function () {
      const soleTrader = twoincSelectWooHelperShipping.soleTrader;
      if (!soleTrader.soleTraderAdopted || !jQuery(this).prop("readonly")) return;
      soleTrader.reopenSearch();
    });

    // Click-to-reopen out of an adopted sole trader (TWO-40, reported live)
    // — see `reopenSearch()`'s own comment. A plain delegated binding is
    // fine here, unlike `searchCompanyBtnId`'s: these are static inputs
    // present from page load, not a button built and rebuilt on every dropdown
    // open.
    $body.on("click", "#billing_company, #company_id", function () {
      // Only where the click has no other meaning: the readonly lock an
      // adoption applies. Ungated (woocommerce-plugin PR #502) it cleared
      // the capture and
      // destroyed an adopted sole trader on any click into either field.
      if (!twoincSoleTrader.soleTraderAdopted || !jQuery(this).prop("readonly")) return;
      twoincSoleTrader.reopenSearch();
    });

    // Both of these disarm an in-flight check, so both have to take the loading
    // state down with it — see abandonOrderIntentCheck()'s own comment for why
    // `checkout_error` is the worse of the two to leave spinning.
    $body.on("click", "#place_order", function () {
      // This now ABORTS an outstanding order-intent POST, where it used to only
      // Disarms any in-flight order-intent request. That response is the
      // only writer of `#tracking_id`; in practice none is lost, since
      // WooCommerce serialises the form after this handler runs, so a
      // response that hadn't already landed would have missed the
      // submission anyway.
      Twoinc.getInstance().abandonOrderIntentCheck();
    });

    // Terms: a refused submit has to leave the chips on what the server holds.
    $body.on("checkout_error", function () {
      twoincTermChips.resync();
    });

    $body.on("checkout_error", function () {
      // Abandon, then re-arm. The buyer is still on the page and about to
      // correct a field, but `checkout_error` does not fire
      // `updated_checkout`, so nothing else would run another check — the
      // tile would sit blank for the rest of the page. `getApproval()`
      // no-ops when the form is not ready, so this costs nothing on errors
      // unrelated to this gateway.
      // Re-arm only if a check was actually interrupted: unconditionally,
      // `getApproval()`'s own clear would wipe a perfectly good verdict
      // that the abandon had just been careful to leave alone.
      if (Twoinc.getInstance().abandonOrderIntentCheck()) {
        Twoinc.getInstance().getApproval();
      }
    });

    setInterval(function () {
      if (Twoinc.getInstance().orderIntentCheck.pendingCheck) Twoinc.getInstance().getApproval();
      twoincDomHelper.saveCheckoutInputs();
    }, 3000);

    // Add customization for current theme if any
    twoincDomHelper.insertCustomCss();

    // Both of these re-toggle the company fields themselves, at the point they
    // write `#company_id` (TWO-25326) — the toggle earlier in this function
    // ran before either of them, against an empty input.
    twoincDomHelper.loadUserMetaInputs();
    if (loadSavedInputs) {
      twoincDomHelper.loadStorageInputs();
      // loadStorageInputs() writes `#company_id`/`#billing_company` with bare
      // `.val()` assignments, so unlike the pass above it re-toggles nothing
      // and captures nothing. For a guest that pass is the only one that ever
      // supplies a company, so without this the restored pair carries no
      // pairing tag and a restored sole trader never reaches `sole_trader`
      // mode.
      twoincDomHelper.restoreCapturedCompany();
    }

    // Seed the country tracker here — after the two restore passes above,
    // not next to the binding that reads it (TWO-24867 / TWO-25326).
    //
    // `loadStorageInputs()` writes #billing_country with `selectElem.value =`
    // and fires no `change`. Seeded before it, the tracker would hold the
    // country the page was rendered with while the field held the restored
    // one, and the first re-render afterwards would read the difference as
    // a real country change — destroying the company and address that same
    // restore had just put back.
    //
    // Seeding at all is what tells the two first-event cases apart: with no
    // seed the first country the page ever sees is adopted rather than
    // acted on — right for the re-render WooCommerce fires at init, wrong
    // for a buyer who changes country before any re-render happens.
    //
    // Through `seedCountry()`, which goes through `countryDidChange`, so this
    // file has exactly one writer for the tracker; it seeds the clear tracker
    // too (TWO-27235).
    twoincSelectWooHelper.seedCountry();

    // The delivery control's tracker needs the same seed as billing's above:
    // unseeded, its first `previous` is null, so `countryDidChange` reads the
    // buyer's FIRST shipping-country change as "no previous country to have
    // moved away from" and swallows it — leaving a shipping company captured
    // under a country the buyer has left.
    twoincSelectWooHelperShipping.seedCountry();

    // Mint eagerly and unconditionally, once per checkout load (TWO-40) —
    // never gated on the country selected above. Idempotent (`primeTokens`
    // no-ops once `tokens` is set), so it's safe to reach this
    // `initialize()` call more than once; it isn't, because of the guard at
    // the top of this method, but the safety costs nothing to keep.
    twoincSelectWooHelper.soleTrader.primeTokens();
    twoincSelectWooHelperShipping.soleTrader.primeTokens();

    // The FIRST per-country availability resolve; `updated_checkout` re-runs
    // it. Cached per country, so that re-run costs nothing extra.
    twoincSelectWooHelper.soleTrader.refresh();
    twoincSelectWooHelperShipping.soleTrader.refresh();

    setTimeout(function () {
      twoincDomHelper.saveCheckoutInputs();
      Twoinc.getInstance().customerCompany = twoincDomHelper.getCompanyData();
      Twoinc.getInstance().customerRepresentative = twoincDomHelper.getRepresentativeData();
      twoincSelectWooHelper.renderCompanySummary();
      Twoinc.getInstance().getApproval();
    }, 1000);
    this.updateElements();
    this.isInitialized = true;
  }

  /**
   * Get singleton instance
   */
  static getInstance() {
    if (!instance) instance = new Twoinc();
    return instance;
  }

  /**
   * Check if all the required details are collected
   *
   * @returns {boolean}
   */
  updateElements() {
    // Clear the verdict, not the loading state. This runs on every
    // `updated_checkout`, and WooCommerce fires that for a shipping-method
    // change or a coupon — neither of which has any bearing on a request
    // already in flight.
    twoincDomHelper.clearIntentVerdicts();

    // Check approval again
    this.getApproval();
  }

  /**
   * Check if all the required details are collected
   *
   * @returns {boolean}
   */
  isReadyApprovalCheck() {
    if (window.twoinc.enable_order_intent !== "yes") {
      return false;
    }

    if (!Twoinc.getInstance().customerCompany.organization_number) {
      return false;
    }

    let values = [].concat(Object.values(this.customerCompany));

    return !twoincUtilHelper.isAnyElementEmpty(values);
  }

  /**
   * Retire whatever order-intent request is in flight.
   *
   * Bumping the counter is what makes the response a no-op; the abort is
   * purely so the connection is not held open for an answer nobody will
   * read. The order matters: the counter moves first, so the `.fail` that
   * jQuery synchronously runs for an abort already fails its own
   * `stillCurrent()` check and cannot deselect the gateway or paint a
   * decline.
   *
   * @returns {void}
   */
  supersedeInFlightOrderIntent() {
    if (this.orderIntentCheck.inFlightXhr) twoincDiagTemp.note("SUPERSEDE " + twoincDiagTemp.caller()); // [DIAG TEMP TWO-27630]
    this.orderIntentCheck.seq += 1;
    this.orderIntentCheck.inFlightSeq = null;
    const xhr = this.orderIntentCheck.inFlightXhr;
    this.orderIntentCheck.inFlightXhr = null;
    if (xhr && typeof xhr.abort === "function") xhr.abort();
  }

  /**
   * Stop the armed order-intent check and take the tile back to neutral.
   *
   * Used where a check ends with a REQUEST outstanding, or with its verdict paint
   * still pending — the two states in which something of this check's is on screen
   * and nothing else will take it down:
   *
   *   - Place Order clicked, or `checkout_error` fired, mid-request (and
   *     `checkout_error` does NOT trigger `updated_checkout`, so nothing
   *     re-renders the tile afterwards — the spinner would sit beside the
   *     validation errors for the rest of the page);
   *   - the form went incomplete while a request was in flight or a paint pending.
   *
   * NOT used where a check ends before its request goes out: no loading state is
   * up then, so there is nothing to take down and the blanket reset below would
   * only wipe whatever else the tile was showing.
   *
   * `togglePaySubtitleDesc()` with no argument is the blanket hide-every-pay-box
   * reset, which is the right end state: there is no verdict to show, and
   * whatever verdict was on screen before belonged to a question that has since
   * changed.
   */
  abandonOrderIntentCheck() {
    // Only touch the UI when there was actually something in flight.
    // `#place_order` fires on clicks that never submit — an HTML5
    // constraint failure, WooCommerce's own client-side validation — and
    // `checkout_error` fires for errors unrelated to this gateway, such as
    // a missing postcode. Resetting unconditionally would wipe a
    // perfectly good verdict in both cases, and neither fires
    // `updated_checkout`, so nothing would bring it back.
    // `inFlightSeq` is included because the interval is disarmed before
    // the request goes out, so for the whole duration of the XHR every
    // other flag here reads falsy — an abandon in that window would
    // otherwise skip the reset and leave the loader on screen with its
    // response orphaned.
    // One question, not two: resetting for a merely armed check is safe
    // because every route that arms a check calls `clearIntentVerdicts()`
    // in the same breath, so "armed" already implies nothing of ours is
    // on screen.
    const wasRunning =
      this.orderIntentCheck.interval !== null ||
      this.orderIntentCheck.renderInterval !== null ||
      this.orderIntentCheck.inFlightSeq !== null ||
      this.orderIntentCheck.rateLimitRetryTimer !== null ||
      this.orderIntentCheck.pendingCheck;

    clearInterval(this.orderIntentCheck.interval);
    this.orderIntentCheck.interval = null;
    clearInterval(this.orderIntentCheck.renderInterval);
    this.orderIntentCheck.renderInterval = null;
    window.clearTimeout(this.orderIntentCheck.rateLimitRetryTimer);
    this.orderIntentCheck.rateLimitRetryTimer = null;
    this.orderIntentCheck.pendingCheck = false;

    this.supersedeInFlightOrderIntent();

    if (wasRunning) {
      twoincDomHelper.togglePaySubtitleDesc();
    }

    // Returned so callers can tell "I stopped something" from "there was
    // nothing to stop" — `checkout_error` re-arms only in the first case.
    return wasRunning;
  }

  /**
   * Re-arm the check once the backoff window has elapsed.
   *
   * Only `updated_checkout` re-arms otherwise, and a buyer who has finished
   * typing fires no more of them — they would sit on the busy box until they
   * touched the form again, long after the shop would have served them.
   */
  scheduleRateLimitRetry() {
    const state = this.orderIntentCheck;
    window.clearTimeout(state.rateLimitRetryTimer);
    state.rateLimitRetryTimer = null;

    // A few ms past the deadline, so the re-armed check does not race the
    // `Date.now() < rateLimitedUntil` guard it has to clear.
    const wait = state.rateLimitedUntil - Date.now() + 50;
    if (!(wait > 0)) return;
    state.rateLimitRetryTimer = window.setTimeout(function () {
      const check = Twoinc.getInstance().orderIntentCheck;
      check.rateLimitRetryTimer = null;
      // A later refusal may have pushed the deadline out from under this one.
      if (Date.now() < check.rateLimitedUntil) return;
      Twoinc.getInstance().getApproval();
    }, wait);
  }

  /**
   * Drop any captured company whose address has since moved to another
   * country, and say whether the order company is now safe to send
   * (TWO-26286).
   *
   * A company is found under one country's register, and its number means
   * nothing under another. The country handlers clear a capture on a country
   * `change`, but block checkout moves the country into the classic fields
   * with no event, so a delivery-role capture outlived the move and the next
   * check paired the new country with the old company's number. Checking the
   * capture itself, here, holds whichever way the country moved.
   *
   * A role mid sole-trader decision is left alone, as the country handlers
   * leave it; its pair is still refused below.
   *
   * @returns {boolean} false while the order company still pairs a number with
   *   another country, in which case nothing may be sent
   */
  withdrawCrossCountryCompany() {
    let withdrew = false;
    twoincCompanySearchControls.forEach(function (search) {
      if (!twoincCompanyCapture.isFromAnotherCountry(search.role)) return;
      if (search.soleTrader.isDeciding()) return;
      // Answers to questions asked under the outgoing country must not land.
      search.companySearchSeq += 1;
      Twoinc.getInstance().addressStateFor(search.role).lookupSeq += 1;
      search.clearSelectedCompany();
      withdrew = true;
    });
    if (withdrew || twoincCompanyCapture.orderCompanyIsCrossCountry()) {
      twoincCompanyCapture.syncOrderCompany();
    }
    return !twoincCompanyCapture.orderCompanyIsCrossCountry();
  }

  /**
   * Check the company approval status by creating an order intent
   */
  getApproval() {
    // Order creation refuses an empty company number outright (the same guard
    // `process_payment` applies), so a checkout holding none can never pay with
    // Two. Say so here rather than letting the buyer find out at submit —
    // manual entry captures a name and no number, so it reaches submit looking
    // complete.
    // The sole-trader flow mints the number itself, so a checkout mid-flow is
    // not one with no company — it is one a beat away from having one.
    const soleTraderPending =
      twoincSoleTraderLaunching() ||
      twoincCompanySearchControls.some(function (control) {
        return control.soleTrader.isDeciding();
      });
    // First, so a company from another country is gone before anything below
    // reads the record (TWO-26286).
    const sendable = this.withdrawCrossCountryCompany();
    if (
      !sendable ||
      (!twoincUtilHelper.blankToEmpty(this.customerCompany.organization_number) &&
        !soleTraderPending)
    ) {
      if (
        this.orderIntentCheck.inFlightSeq !== null ||
        this.orderIntentCheck.renderInterval !== null
      ) {
        this.abandonOrderIntentCheck();
      }
      twoincDiagTemp.note("GA no-company sendable=" + sendable); // [DIAG TEMP TWO-27630]
      twoincDomHelper.togglePaySubtitleDesc("no-company");
      return;
    }
    twoincDomHelper.clearCompanyRequiredNotice();

    if (!this.isReadyApprovalCheck()) {
      twoincDiagTemp.note("GA not-ready"); // [DIAG TEMP TWO-27630]
      // A form that has become incomplete cannot answer the question a
      // request in flight is asking. Orphan it, and take the loading state
      // down with it — otherwise the spinner runs until a response the
      // checkout will refuse to use finally arrives.
      // A pending paint counts as well as a request in flight: once
      // `stillCurrent()` has released `inFlightSeq` the response is banked
      // and only the paint is left, and letting it land writes a verdict
      // about a form the buyer has since emptied.
      if (
        this.orderIntentCheck.inFlightSeq !== null ||
        this.orderIntentCheck.renderInterval !== null
      ) {
        this.abandonOrderIntentCheck();
      }
      return;
    }

    // Clear the previous verdict here — and only clear it. The loading
    // state goes up where the request is actually issued, in the interval
    // body below.
    //
    // Clearing at this one choke point is the whole of TWO-25326's third
    // requirement, and it has to be here rather than per-caller: several
    // of the routes in did no clearing of their own, so the buyer changing
    // company kept reading "<old company> is not available for this
    // order" until the new result arrived.
    //
    // Showing the loader here too was tried and reverted: it decoupled the
    // loading state's lifetime from the request's, producing stranded,
    // blanked and duplicated spinners. Tied to the request instead, the
    // loader is up exactly while a request is outstanding, by
    // construction rather than by patching every exit.
    //
    // Above the interval guard on purpose: a call arriving while a check
    // is already armed is a newer question, so the older verdict is stale
    // from this moment either way.
    twoincDomHelper.clearIntentVerdicts();

    twoincDiagTemp.count("GA-armed"); // [DIAG TEMP TWO-27630]
    twoincDiagTemp.note("GA arm " + (this.orderIntentCheck.interval ? "pending " : "new ") + twoincDiagTemp.caller()); // [DIAG TEMP TWO-27630]
    if (this.orderIntentCheck.interval) {
      this.orderIntentCheck.pendingCheck = true;
      return;
    }

    this.orderIntentCheck.interval = setInterval(function () {
      // Asked again on the tick that sends: the country can move in the second
      // between arming and here (TWO-26286).
      const hadCompany = twoincUtilHelper.blankToEmpty(
        Twoinc.getInstance().customerCompany.organization_number
      );
      const sendable = Twoinc.getInstance().withdrawCrossCountryCompany();
      const withdrawn =
        hadCompany &&
        !twoincUtilHelper.blankToEmpty(Twoinc.getInstance().customerCompany.organization_number);
      twoincDiagTemp.note("TICK sendable=" + sendable + " withdrawn=" + withdrawn); // [DIAG TEMP TWO-27630]
      if (!sendable || withdrawn) {
        // The same prompt the arming path shows, so the buyer knows to pick again.
        Twoinc.getInstance().abandonOrderIntentCheck();
        twoincDomHelper.togglePaySubtitleDesc("no-company");
        return;
      }
      // Only the buyer is sent: the server composes amounts and lines from the cart (TWO-26092).
      let jsonBody = JSON.stringify({
        buyer: {
          company: Twoinc.getInstance().customerCompany,
          representative: Twoinc.getInstance().customerRepresentative
        }
      });

      // Posted beside the body: the server applies it before recalculating the cart's surcharge.
      const selectedTerm = jQuery("input[name='two_selected_term']").first().val() || "";
      // The displayed total and term key the verdict cache, so a changed cart is asked about again.
      // With no readable total every cart would share one key, so nothing is cached.
      const total = twoincDomHelper.getPrice("order-total");
      const hashedBody =
        total == null
          ? null
          : twoincUtilHelper.getUnsecuredHash(jsonBody + "|" + total + "|" + selectedTerm);
      twoincDiagTemp.note("TICK body " + jsonBody.slice(0, 120) + " t=" + total); // [DIAG TEMP TWO-27630]
      if (hashedBody && Twoinc.getInstance().orderIntentLog[hashedBody]) {
        twoincDiagTemp.note("TICK cached"); // [DIAG TEMP TWO-27630]
        // This body has already been answered — render the cached verdict
        // and disarm: leaving the interval running would re-render the
        // cached verdict every second forever, and leave `pendingCheck`
        // permanently set, keeping the 3s poller re-entering
        // `getApproval()` indefinitely.
        clearInterval(Twoinc.getInstance().orderIntentCheck.interval);
        Twoinc.getInstance().orderIntentCheck.interval = null;
        Twoinc.getInstance().orderIntentCheck.pendingCheck = false;
        // And retire anything in flight: a request issued for an earlier
        // body can still be outstanding here, and its answer would land
        // afterwards and paint over the verdict this branch is about to
        // show — the cached one being, by construction, the answer to the
        // body the form holds right now.
        Twoinc.getInstance().supersedeInFlightOrderIntent();
        // Named from the record the cached body was built from (TWO-27373).
        // A live field read here named the billing field's company, which is
        // not the order's when the delivery address supplies it.
        const [cachedAction, cachedSelector] =
          Twoinc.getInstance().orderIntentLog[hashedBody].split("|");
        twoincDomHelper.togglePaySubtitleDesc(
          cachedAction,
          cachedSelector,
          twoincDomHelper.readCompanyLabelFromRecord()
        );
        return;
      }
      if (!Twoinc.getInstance().isReadyApprovalCheck()) {
        twoincDiagTemp.note("TICK not-ready"); // [DIAG TEMP TWO-27630]
        // Nothing of this check is on screen yet — the loading state goes
        // up with the request, below — so this is a disarm, and
        // abandonOrderIntentCheck()'s reset is a no-op unless an earlier
        // check left a request or a paint outstanding. Reachable whenever
        // the buyer empties a required field in the second between arming
        // and this tick.
        Twoinc.getInstance().abandonOrderIntentCheck();
        return;
      }

      clearInterval(Twoinc.getInstance().orderIntentCheck.interval);
      Twoinc.getInstance().orderIntentCheck.interval = null;
      Twoinc.getInstance().orderIntentCheck.pendingCheck = false;

      twoincDiagTemp.note("TICK send"); // [DIAG TEMP TWO-27630]
      if (Date.now() < Twoinc.getInstance().orderIntentCheck.rateLimitedUntil) {
        Twoinc.getInstance().supersedeInFlightOrderIntent();
        Twoinc.getInstance().scheduleRateLimitRetry();
        twoincDomHelper.togglePaySubtitleDesc("errored", ".twoinc-busy-retry");
        return;
      }

      // Re-asserted rather than relied upon from getApproval(): a `pendingCheck`
      // re-arm comes straight back here.
      twoincDomHelper.togglePaySubtitleDesc("checking-intent");

      // Retire the previous request before issuing this one: the interval
      // is disarmed before a request goes out, so nothing stops a second
      // check arming and POSTing while the first was still outstanding —
      // at one per second against a 30s timeout, up to thirty in flight,
      // all but the last already superseded. This also claims this
      // request's place in the queue, so both handlers can tell whether
      // they are still the newest question asked (see `seq`/`inFlightSeq`).
      Twoinc.getInstance().supersedeInFlightOrderIntent();
      const seq = Twoinc.getInstance().orderIntentCheck.seq;
      Twoinc.getInstance().orderIntentCheck.inFlightSeq = seq;
      // The company this request is about, captured now rather than
      // re-read when its verdict is painted, and read from
      // `customerCompany` — the same record the request body above is
      // built from, rather than the capture pair's fields, which can
      // diverge from it (see `clearCompanyIfCountryStale()`).
      const companyLabel = twoincDomHelper.readCompanyLabelFromRecord();

      /**
       * Is this response still the one the checkout is waiting for?
       *
       * Also clears `inFlightSeq` when it is, so the abandon gate stops counting
       * this request as running.
       *
       * @returns {boolean}
       */
      const stillCurrent = function () {
        if (seq !== Twoinc.getInstance().orderIntentCheck.seq) return false;
        Twoinc.getInstance().orderIntentCheck.inFlightSeq = null;
        // Released with it, or the abort in supersedeInFlightOrderIntent() would
        // be aimed at a jqXHR that has already settled — harmless, but it would
        // also keep a reference to every response for the life of the page.
        Twoinc.getInstance().orderIntentCheck.inFlightXhr = null;
        return true;
      };

      // Create an order intent
      const approvalResponse = jQuery.ajax({
        url: twoincUtilHelper.proxyUrl("order_intent_url"),
        dataType: "json",
        method: "POST",
        // Bounded, like the company-search transport already is. A request
        // that never settles calls neither handler, and both the loader
        // coming down and the verdict appearing hang off those handlers —
        // so a hung connection would mean "Checking availability" for the
        // rest of the page. A timeout arrives as a `.fail` with status 0,
        // which paints the generic decline and is deliberately not cached.
        timeout: 30000,
        data: {
          csrf_token: twoincUtilHelper.proxyCsrfToken(),
          intent: jsonBody,
          two_selected_term: selectedTerm
        }
      });
      Twoinc.getInstance().orderIntentCheck.inFlightXhr = approvalResponse;

      approvalResponse.done(function (response) {
        twoincDiagTemp.note("INTENT done approved=" + (response && response.approved)); // [DIAG TEMP TWO-27630]
        if (!stillCurrent()) return;

        // A 200 whose JSON body parses to `null` — or to anything that is
        // not an object — makes every read below a TypeError. It throws
        // after `stillCurrent()` has released `inFlightSeq`/`inFlightXhr`
        // and before the paint is armed, so the loader would be stranded
        // for the rest of the page with nothing left able to reset it.
        // Normalising to `{}` sends it down the not-approved branch,
        // which is the right reading of an unusable body.
        const body = response && typeof response === "object" ? response : {};

        // Store the approved state
        Twoinc.getInstance().isTwoincApproved = body.approved;

        if (!body.approved) {
          twoincDomHelper.deselectPaymentMethod();
        }

        // Update tracking number
        if (body.tracking_id && document.querySelector("#tracking_id")) {
          document.querySelector("#tracking_id").value = body.tracking_id;
        }

        // Display messages and update order intent logs. The hash is
        // passed rather than read back off a shared slot: because the
        // interval is disarmed before the request goes out, a second
        // check could be armed and overwrite that slot while the first
        // was still in flight, mis-filing the first response under the
        // second request's body.
        //
        // `false` is "this is not a failure" — read from the jQuery
        // callback we are in rather than sniffed off the payload: jQuery
        // hands `.done` the parsed response body, so a `status` field in
        // that body would otherwise be read as an HTTP status.
        Twoinc.getInstance().processOrderIntentResponse(body, hashedBody, false, companyLabel);
      });

      approvalResponse.fail(function (response) {
        twoincDiagTemp.note("INTENT fail " + (response && response.status) + " " + (response && response.statusText)); // [DIAG TEMP TWO-27630]
        if (!stillCurrent()) return;

        // The shop's own limiter, not a credit decision — deselecting here
        // would show a false decline to everyone behind one office address.
        if (response && response.status === 429) {
          Twoinc.getInstance().orderIntentCheck.rateLimitedUntil =
            Date.now() + twoincUtilHelper.retryAfterMs(response);
          Twoinc.getInstance().scheduleRateLimitRetry();
          twoincDomHelper.togglePaySubtitleDesc("errored", ".twoinc-busy-retry");
          return;
        }

        // Store the approved state
        Twoinc.getInstance().isTwoincApproved = false;

        twoincDomHelper.deselectPaymentMethod();

        // Display messages and update order intent logs
        Twoinc.getInstance().processOrderIntentResponse(response, hashedBody, true, companyLabel);
      });
    }, 1000);
  }

  /**
   * Update page after order intent request complete
   */
  processOrderIntentResponse(response, hashedBody, isFailure, companyLabel) {
    let displayMsgId = "";
    let invalidFields = [];

    if (response.approved) {
      displayMsgId = "intent-approved";
    } else {
      // Display error messages
      displayMsgId = "errored|.twoinc-err-payment-default";
      // `isFailure &&`: on the success path `response` is the parsed
      // response body, so an API that returns a field called `status`
      // would otherwise send a perfectly good 200 down the HTTP-error
      // branch below.
      if (isFailure && response.status >= 400) {
        // @TODO: use the error code returned by the API
        //
        // Two fixes here, both about this function throwing before it reaches
        // the render below — which is the ONLY thing that takes the loading
        // state down, so a throw here now leaves "Checking availability" on
        // screen for the rest of the page.
        //
        // 1. `responseJSON` is undefined for any failure that did not carry a
        //    JSON body — a proxy 502 with an HTML error page, a parse error —
        //    and `"error_details" in undefined` is a TypeError. Guarded by
        //    reading the field off the object only when there is an object.
        // 2. `invalidFields.append(...)` — Array has no `append`, so the ONE
        //    route to the phone-number box has always thrown, which is why that
        //    box has never been seen. `push`.
        let errMsg = response.responseJSON;
        if (errMsg && typeof errMsg !== "string") {
          if (errMsg["error_details"]) {
            errMsg = errMsg["error_details"];
          } else if (errMsg["error_code"]) {
            errMsg = errMsg["error_code"];
          }
        }

        if (typeof errMsg === "string" && errMsg.includes("Invalid phone number")) {
          displayMsgId = "errored|.twoinc-err-phone-number";
          invalidFields.push("billing_phone_field");
        }
      }

      // Cache the verdict against the request body that produced it — but
      // only when it is a verdict.
      //
      // The cached branch disarms the timer and issues no request, so a
      // cached answer is permanent for the rest of the page. That is right
      // for an answer and catastrophic for a hiccup: one dropped
      // connection would decline this cart and company until the buyer
      // reloaded.
      //
      // A declining 200 is an answer. So is most of the 4xx range — the
      // backend refusing this order with a reason. Not cacheable: anything
      // on the transport (status 0, our own timeout), any 5xx, and the
      // four 4xx codes that mean "ask again" rather than "no" — 401 and
      // 403 (a session or key that can be refreshed), 408 (a timeout the
      // server noticed first) and 429 (rate limiting).
      const RETRYABLE = [401, 403, 408, 429];
      const cacheable =
        !isFailure ||
        (response.status >= 400 && response.status < 500 && !RETRYABLE.includes(response.status));
      if (hashedBody && cacheable) {
        this.orderIntentLog[hashedBody] = displayMsgId;
      }
    }

    // Paint the verdict, once WooCommerce is not mid-re-render — its own
    // `updated_checkout` rebuilds the payment box and would discard anything
    // written into it.
    //
    // Bounded, and cancellable. This is the only code that takes the
    // loading state down, so an overlay that never clears would mean
    // "Checking availability" for the rest of the page. The timer is kept
    // on the instance rather than a local so abandonOrderIntentCheck() can
    // reach it: a Place Order click resets the tile, and an unreachable
    // copy would paint a verdict back onto a checkout already mid-submit.
    let renderWaitTicks = 0;
    // The paint is tied to the check that produced it. Neither the issue
    // path nor the cached branch clears `renderInterval`, so a paint
    // still pending from an earlier response would fire afterwards and
    // put a stale verdict over the loader — or over the verdict — of the
    // check that superseded it.
    const paintSeq = this.orderIntentCheck.seq;
    clearInterval(this.orderIntentCheck.renderInterval);
    this.orderIntentCheck.renderInterval = setInterval(() => {
      if (paintSeq !== this.orderIntentCheck.seq) {
        clearInterval(this.orderIntentCheck.renderInterval);
        this.orderIntentCheck.renderInterval = null;
        return;
      }
      if (jQuery("#payment .blockOverlay").length === 0) {
        const parts = displayMsgId.split("|");
        twoincDomHelper.togglePaySubtitleDesc(parts[0], parts[1], companyLabel);
        for (let fld of invalidFields) {
          twoincDomHelper.markFieldInvalid(fld);
        }
        clearInterval(this.orderIntentCheck.renderInterval);
        this.orderIntentCheck.renderInterval = null;
        return;
      }
      if (++renderWaitTicks >= 10) {
        // Give up on this paint only, rather than calling
        // abandonOrderIntentCheck(): that helper also bumps the
        // supersession counter and clears `pendingCheck`, neither of
        // which has anything to do with an overlay refusing to clear —
        // bumping the counter here would silently orphan a newer check
        // already armed while this paint was waiting.
        clearInterval(this.orderIntentCheck.renderInterval);
        this.orderIntentCheck.renderInterval = null;

        // Reset unconditionally: getting here means `paintSeq === seq`
        // (the guard above would have returned otherwise), and issuing a
        // request bumps `seq` after this paint's `paintSeq` was captured
        // — so an outstanding request implies `paintSeq !== seq`, and
        // `inFlightSeq` is always null at this line. A neutral tile is
        // therefore always the right end state here.
        twoincDomHelper.togglePaySubtitleDesc();
      }
    }, 1000);
  }

  /**
   * One address role's registry-address state, created on first use.
   *
   *  - `registryApplied`: the role's address fields hold a registry lookup's
   *    result rather than the buyer's own (typed or account-prefilled)
   *    address, so disowning the company may clear them (TWO-25288).
   *  - `lookupSeq`: monotonic supersession counter for that role's address
   *    lookup (TWO-24867) — bumped by every lookup on the role and by every
   *    real change of THAT role's country.
   *  - `registryPhone`: the registry phone `applyRegistryPhone()` last wrote
   *    onto the role, or "" (TWO-27159). Kept apart from the field's written
   *    marker, which a sole trader's verified phone shares, so only the
   *    registry's number is ever retracted.
   *
   * @param {string} [role]
   * @returns {{registryApplied: boolean, lookupSeq: number, registryPhone: string}}
   */
  addressStateFor(role) {
    const key = role || twoincAddressRoles.invoice();
    if (!this.addressState[key]) {
      this.addressState[key] = { registryApplied: false, lookupSeq: 0, registryPhone: "" };
    }
    return this.addressState[key];
  }

  /**
   * Look the picked company's registry address up and write it onto the
   * address form of the role that picked it.
   *
   * @param {Object} selectedCompany
   * @param {string} [role] address role of the control the pick came from
   */
  addressLookup(selectedCompany, role) {
    const self = this;
    const addressRole = role || twoincAddressRoles.invoice();
    const state = self.addressStateFor(addressRole);
    // Supersession, not cancellation (TWO-24867). Two independent things can
    // make this response wrong by the time it arrives: a newer lookup (the
    // buyer picked a different company) and a country change (the buyer
    // corrected a mis-clicked country). The sequence number catches the
    // first, the country snapshot the second — a country switched away from
    // and back again between request and response leaves the sequence stale
    // but the country matching, and vice versa, so both are needed.
    const seq = (state.lookupSeq += 1);
    const requestCountry = twoincAddressRoles.country(addressRole);
    const addressResponse = jQuery.ajax({
      dataType: "json",
      url: twoincUtilHelper.proxyUrl("company_by_id_url"),
      data: { csrf_token: twoincUtilHelper.proxyCsrfToken(), lookup_id: selectedCompany.lookup_id }
    });
    addressResponse.done(function (response) {
      if (seq !== state.lookupSeq) return;
      // An empty reading on EITHER side means the field was mid-replacement,
      // not that the country moved — discarding a good registry address on it
      // would be a silent failure with no retry and no message. Both sides
      // matter: a lookup issued during a replacement snapshots "", and
      // comparing that against a known country would drop every response.
      // Only two countries that are both known AND different are grounds to
      // drop this.
      const landedCountry = twoincAddressRoles.country(addressRole);
      if (requestCountry && landedCountry && landedCountry !== requestCountry) return;
      // Use new address lookup by default
      // Length, not truthiness: an empty list carries no record, and clearing on it would blank a
      // captured address the buyer still has.
      if (response.addresses && response.addresses.length) {
        // Cleared first because setAddress writes only what the payload carries: a component the
        // new record omits would otherwise keep the outgoing company's value.
        self.clearAddress(addressRole);
        self.setAddress(response.addresses[0], addressRole);
        self.applyRegistryPhone(response.addresses[0].phone_number, addressRole);
        // Only here, on the branch that actually writes registry data. A
        // buyer's own address (account-prefilled, or typed by hand) never
        // goes through this path, so this flag distinguishes the two —
        // `#company_id` being non-empty does not: it is also written by
        // account-restore and sole-trader code with no lookup behind it, and
        // is empty for company hits that carry no organisation number even
        // though a lookup DID run for them.
        state.registryApplied = true;
        return;
      }
      // A pick that fills nothing still replaces the company, so the previous
      // pick's registry phone goes; the address is left as it was (TWO-27159).
      self.retractRegistryPhone(addressRole);
    });
    addressResponse.fail(function (jqXHR) {
      if (seq !== state.lookupSeq) return;
      // As a pick that fills nothing, whatever the failure (TWO-27159).
      self.retractRegistryPhone(addressRole);
      // Only the shop's own limiter earns the "wait a moment" copy: it is the
      // one failure that retrying does fix. Anything else keeps its silence,
      // where the buyer types the address themselves.
      if (!jqXHR || jqXHR.status !== 429) return;
      twoincDomHelper.togglePaySubtitleDesc("errored", ".twoinc-busy-retry");
      const paintSeq = twoincDomHelper.payBoxPaintSeq;

      // Nothing retries a lookup on the buyer's behalf, and with order intent
      // switched off no getApproval() comes along to repaint the box either.
      window.clearTimeout(self.addressLookupNoticeTimer);
      self.addressLookupNoticeTimer = window.setTimeout(function () {
        self.addressLookupNoticeTimer = null;
        if (seq !== state.lookupSeq) return;
        // Anything that has since painted the pay box owns it now — including
        // a repaint of this same box, on a window of its own that outlives this
        // one. `togglePaySubtitleDesc()` hides every box, so retiring a notice
        // this timer no longer owns would leave the buyer with no explanation.
        if (twoincDomHelper.payBoxPaintSeq !== paintSeq) return;
        twoincDomHelper.togglePaySubtitleDesc();
      }, twoincUtilHelper.retryAfterMs(jqXHR));
    });
  }

  /**
   * Write an address that arrived in an external payload onto ONE role's
   * address form — the role of the control that captured the company it
   * belongs to, never a fixed one (TWO-40).
   *
   * ONE routing table for every such payload — the registry address behind a
   * company-search pick and the sole-trader autofill buyer alike. Sole trader
   * is deliberately NOT special-cased here; it was on the platform this ports
   * from, and the divergence is what let the two paths drift.
   *
   *   - `building`/`apartment` present → they go on line 1 and `street` goes
   *     on line 2.
   *   - `building`/`apartment` absent → `street` goes on line 1 and line 2 is
   *     left ALONE. Not blanked: this function's job is to write what the
   *     payload carries, and a payload with nothing for line 2 says nothing
   *     about line 2. Clearing a captured address is `clearAddress()`.
   *   - No dedup between the two lines even when they come out textually
   *     identical — some real addresses genuinely repeat.
   *   - `region` goes to the state/county control when the country's address
   *     format has one, else onto the city with a comma (`"Ashford, Kent"`).
   *
   * `street_address` is accepted as a synonym for `street`, which is what the
   * company-address endpoint calls the same field.
   *
   * @param {Object} address
   * @param {string} [role] address role to write onto
   * @returns {void}
   */
  setAddress(address, role) {
    const payload = address || {};
    role = role || twoincAddressRoles.invoice();
    const street = twoincUtilHelper.blankToEmpty(
      payload.street !== undefined ? payload.street : payload.street_address
    );
    const premises = [payload.building, payload.apartment]
      .map(twoincUtilHelper.blankToEmpty)
      .filter(Boolean)
      .join(" ");

    const write = function (name, value) {
      jQuery(twoincAddressRoles.field(role, name)).val(value).attr(ADDRESS_WRITTEN_ATTR, value);
    };
    if (premises) {
      write("address_1", premises);
      write("address_2", street);
    } else {
      write("address_1", street);
    }
    write("city", twoincUtilHelper.blankToEmpty(payload.city));
    write("postcode", twoincUtilHelper.blankToEmpty(payload.postal_code));
    // Stamped like the lines above, so a later sole-trader autofill may replace it (TWO-26775).
    if (Twoinc.getInstance().setRegion(role, payload.region)) {
      const $state = jQuery(twoincAddressRoles.field(role, "state"));
      $state.attr(ADDRESS_WRITTEN_ATTR, twoincUtilHelper.blankToEmpty($state.val()));
    }

    // Update order review in case there is a shipping change
    jQuery(document.body).trigger("update_checkout");
  }

  /**
   * Write the company's registered phone from a company pick onto the phone
   * field of the role whose address the same pick wrote (TWO-27159, as
   * PrestaShop, OpenCart and Magento).
   *
   * A registry phone replaces whatever the field holds, as the address fields
   * do. A pick whose register has no phone writes nothing, and clears only a
   * registry phone this role was given that the buyer has not since changed,
   * so company B never leaves company A's number standing. A phone the buyer
   * typed or edited is never cleared.
   *
   * @param {*} phone the address's `phone_number`, absent when the register has none
   * @param {string} role
   * @returns {boolean} whether the field changed
   */
  applyRegistryPhone(phone, role) {
    const value = twoincUtilHelper.blankToEmpty(phone);
    if (!value) return this.retractRegistryPhone(role);
    const $field = jQuery(twoincAddressRoles.field(role, "phone"));
    if (!$field.length) return false;
    this.addressStateFor(role).registryPhone = value;
    $field.val(value).attr(ADDRESS_WRITTEN_ATTR, value);
    return true;
  }

  /**
   * Clear the registry phone `applyRegistryPhone()` wrote onto a role, where
   * the field still holds it, and forget the record (TWO-27159).
   *
   * @param {string} role
   * @returns {boolean} whether the field was cleared
   */
  retractRegistryPhone(role) {
    const state = this.addressStateFor(role);
    const written = state.registryPhone;
    state.registryPhone = "";
    if (!written) return false;
    const $field = jQuery(twoincAddressRoles.field(role, "phone"));
    if (twoincUtilHelper.blankToEmpty($field.val()) !== written) return false;
    $field.val("").removeAttr(ADDRESS_WRITTEN_ATTR);
    return true;
  }

  /**
   * Write an adopted sole trader's address and phone onto a role (TWO-26775).
   *
   * Unlike `setAddress()`, a blank is not a value: each field is written only
   * when the buyer record carries something for it, and a blank clears a field
   * only while it still holds what the plugin itself wrote there, so a record
   * missing a field never wipes the buyer's own typing. The state is filled
   * only while it is empty or still the plugin's, and a region that is blank,
   * absent or matches no state clears it on the same terms. Country, email and the
   * buyer's own names are never written.
   *
   * The phone on the role is the buyer's own from here on, so the record of a
   * registry phone is dropped: a verified number equal to the registry's must
   * survive a country switch (TWO-27159).
   *
   * @param {Object} buyer the autofill buyer
   * @param {string} role
   * @returns {void}
   */
  writeSoleTraderAddress(buyer, role) {
    const blank = twoincUtilHelper.blankToEmpty;
    const source = buyer.billing_address || buyer.address;
    this.addressStateFor(role).registryPhone = "";
    const values = { phone: blank(buyer.phone_number) };
    if (source && typeof source === "object") {
      const street = blank(source.street !== undefined ? source.street : source.street_address);
      const premises = [source.building, source.apartment].map(blank).filter(Boolean).join(" ");
      values.address_1 = premises || street;
      values.address_2 = premises ? street : blank(source.address_line_2);
      values.city = blank(source.city);
      values.postcode = blank(source.postal_code);
    }
    let wroteAddress = false;
    Object.keys(values).forEach((name) => {
      const $field = jQuery(twoincAddressRoles.field(role, name));
      if (this.writeOwnedValue($field, values[name]) && name !== "phone") wroteAddress = true;
    });
    const region = source && typeof source === "object" ? blank(source.region) : "";
    const $state = jQuery(twoincAddressRoles.field(role, "state"));
    // With no state control the region joins the city only when this record wrote the city: never one the buyer typed (TWO-26775).
    const wroteRegion =
      region &&
      (!blank($state.val()) || this.holdsOwnWrite($state)) &&
      this.setRegion(role, region, { appendToCity: !!values.city });
    if (wroteRegion) {
      $state.attr(ADDRESS_WRITTEN_ATTR, blank($state.val()));
      wroteAddress = true;
    } else if (this.writeOwnedValue($state, "")) {
      // A blank, unmatched or absent region retracts a state the plugin wrote, so the previous
      // sole trader's never outlives them; one the buyer chose stays (TWO-27053). selectWoo
      // renders a select's label from its value, so a blanked select needs the change.
      if ($state.is("select")) $state.trigger("change");
      wroteAddress = true;
    }
    if (!wroteAddress) return;
    this.addressStateFor(role).registryApplied = true;
    jQuery(document.body).trigger("update_checkout");
  }

  /** @returns {boolean} whether a field still holds the value the plugin last wrote into it */
  holdsOwnWrite($field) {
    const written = $field.attr(ADDRESS_WRITTEN_ATTR);
    return written !== undefined && written === twoincUtilHelper.blankToEmpty($field.val());
  }

  /**
   * One field of `writeSoleTraderAddress()`'s rule.
   *
   * @returns {boolean} whether the field changed or was claimed
   */
  writeOwnedValue($field, value) {
    if (!$field.length) return false;
    const current = twoincUtilHelper.blankToEmpty($field.val());
    if (value === "") {
      if (current === "" || !this.holdsOwnWrite($field)) return false;
      $field.val("").removeAttr(ADDRESS_WRITTEN_ATTR);
      return true;
    }
    $field.attr(ADDRESS_WRITTEN_ATTR, value);
    if (current !== value) $field.val(value);
    return true;
  }

  /**
   * Best-effort write of a registry `region` onto a role's address form
   * (TWO-40).
   *
   * Text→id matching against a state select is inherently lossy — the registry
   * and WooCommerce's own state lists are two independent vocabularies — so it
   * is attempted and then fallen back on, never assumed. When there is no
   * state control to write to at all (WooCommerce swaps the field for a hidden
   * input on a country whose address format has no state), the region is
   * appended to the city rather than dropped: losing it silently would strip a
   * real part of the buyer's address.
   *
   * A region given as an ISO 3166-2 code for the address's own country
   * (`ES-B` on a Spanish address) is matched by its subdivision part too,
   * which is WooCommerce's own state id for most countries; some, such as
   * Bulgaria, use the whole code (TWO-26174). Block checkout's state field
   * is a plain input, so there the ids come from WooCommerce's own country
   * data. A code is never appended to the city: it is no use to anyone
   * reading the address.
   *
   * @param {string} role
   * @param {*} region
   * @param {{appendToCity?: boolean}} [options] `appendToCity: false` drops a region it cannot put in
   *   the state control instead (no state control, or a select with no matching option), leaving the city untouched
   * @returns {boolean} whether the region went into the state control
   */
  setRegion(role, region, options) {
    const appendToCity = !options || options.appendToCity !== false;
    const value = twoincUtilHelper.blankToEmpty(region);
    if (!value) return false;
    const instance = Twoinc.getInstance();
    const code = instance.ownSubdivisionCode(role, value);

    const $state = jQuery(twoincAddressRoles.field(role, "state"));
    const isSelect = $state.is("select");
    const states = isSelect ? instance.selectStates($state) : instance.countryDataStates(role);
    if (states) {
      const wanted = value.trim().toLowerCase();
      const wantedId = code ? code.toLowerCase() : wanted;
      const hit = states.find(({ id, text }) => {
        const lowerId = id.toLowerCase();
        return text.toLowerCase() === wanted || lowerId === wanted || lowerId === wantedId;
      });
      if (hit) {
        $state.val(hit.id);
        if (isSelect) $state.trigger("change");
        return true;
      }
      if (!code && appendToCity) instance.appendRegionToCity(role, value);
      return false;
    }

    // A hidden input is WooCommerce's marker for "this country's address
    // format has no state field"; a visible text input is a free-text county
    // the region can simply be written into.
    if ($state.length && $state.attr("type") !== "hidden") {
      $state.val(value);
      return true;
    }

    if (!code && appendToCity) instance.appendRegionToCity(role, value);
    return false;
  }

  /**
   * A state select's options as `{id, text}`, the empty placeholder left out.
   *
   * @param {jQuery} $state
   * @returns {Array<{id: string, text: string}>}
   */
  selectStates($state) {
    return $state
      .find("option")
      .toArray()
      .map((option) => ({
        id: twoincUtilHelper.blankToEmpty(jQuery(option).attr("value")),
        text: twoincUtilHelper.blankToEmpty(jQuery(option).text())
      }))
      .filter(({ id }) => id);
  }

  /**
   * The role's country's states from WooCommerce's block checkout settings,
   * as `{id, text}`, or null where there are none to match against (classic
   * checkout, or a country without a state list).
   *
   * @param {string} role
   * @returns {?Array<{id: string, text: string}>}
   */
  countryDataStates(role) {
    const settings = window.wc && window.wc.wcSettings;
    if (!settings || typeof settings.getSetting !== "function") return null;
    const country = twoincUtilHelper.blankToEmpty(
      jQuery(twoincAddressRoles.field(role, "country")).val()
    );
    const data = (settings.getSetting("countryData", {}) || {})[country.toUpperCase()];
    const states = (data && data.states) || {};
    const list = Object.keys(states).map((id) => ({
      id,
      text: twoincUtilHelper.blankToEmpty(states[id])
    }));
    return list.length ? list : null;
  }

  /**
   * The subdivision part of an ISO 3166-2 code for the role's own country
   * (`ES-B` on a Spanish address gives `B`), or null when the region is not
   * one.
   *
   * @param {string} role
   * @param {string} region
   * @returns {?string}
   */
  ownSubdivisionCode(role, region) {
    const match = /^([a-z]{2})-([a-z0-9]{1,3})$/i.exec(region.trim());
    if (!match) return null;
    const country = twoincUtilHelper.blankToEmpty(
      jQuery(twoincAddressRoles.field(role, "country")).val()
    );
    return match[1].toUpperCase() === country.toUpperCase() ? match[2].toUpperCase() : null;
  }

  /**
   * Append a region to the city, comma-separated, unless it is already there.
   *
   * @param {string} role
   * @param {string} region
   * @returns {void}
   */
  appendRegionToCity(role, region) {
    const $city = jQuery(twoincAddressRoles.field(role, "city"));
    if (!$city.length) return;
    const city = twoincUtilHelper.blankToEmpty($city.val());
    if (city.toLowerCase().endsWith(region.toLowerCase())) return;
    $city.val(city ? city + ", " + region : region);
  }

  /**
   * Blank the address fields a captured company's registry address wrote
   * (TWO-40).
   *
   * Split out from `setAddress()`, which now means "write what this payload
   * carries" and therefore deliberately leaves line 2 alone when the payload
   * says nothing about it. Clearing has the opposite requirement — a line 2
   * the registry wrote for the OUTGOING company must not survive — so it is
   * its own function rather than a magic empty payload.
   *
   * The state/county control is cleared too: `setRegion()` writes a registry
   * region onto it, so a replacement whose record omits one would otherwise
   * keep the outgoing company's county.
   *
   * @param {string} [role] address role to clear
   * @returns {void}
   */
  clearAddress(role) {
    role = role || twoincAddressRoles.invoice();
    ["address_1", "address_2", "city", "postcode"].forEach(function (name) {
      jQuery(twoincAddressRoles.field(role, name)).val("");
    });
    // selectWoo renders a state select's label from its value, so a blanked select needs the
    // change to stop showing the county it no longer holds.
    const $state = jQuery(twoincAddressRoles.field(role, "state"));
    if ($state.length) $state.val("").trigger("change");
    jQuery(document.body).trigger("update_checkout");
  }

  /**
   * Handle the woocommerce updated checkout event
   */
  onUpdatedCheckout() {
    // Before anything else: the fragment this fires for has just replaced the
    // consent checkbox with a freshly unticked one.
    twoincTermsConsent.restore();

    // Record the billing country, and nothing else (TWO-24867). A
    // re-render can move the field with no `change` event, and without
    // this the tracker would hold the pre-re-render country for the rest
    // of the page, so a later genuine switch back to that value would
    // read as no change and be swallowed.
    //
    // Deliberately not `syncBillingCountry()`: these re-renders restore
    // the country and the company together, so clearing the capture here
    // would destroy what the same re-render just put back. Throwing away
    // a captured company needs the buyer's gesture, and the `change`
    // event is the only signal of one there is.
    //
    // Record-only is still not the whole answer: a country that moved to
    // something the captured company does not belong to leaves that
    // company captured and approved, surfacing as an opaque
    // order-creation failure. `clearCompanyIfCountryStale` below is the
    // discriminator — it fires on the countries disagreeing, not on the
    // country having moved, so it stays silent on the restore-together
    // case above (TWO-25333).
    const movedCountry = twoincSelectWooHelper.currentCountry();
    if (twoincSelectWooHelper.countryDidChange(movedCountry)) {
      // Invalidating in-flight work is safe here: this discards answers
      // to questions asked under a country that is no longer selected,
      // never captured state, so it is not something the buyer can lose.
      twoincSelectWooHelper.companySearchSeq += 1;
      Twoinc.getInstance().addressStateFor(twoincAddressRoles.invoice()).lookupSeq += 1;

      // Before updateElements() below: clearing before the approval pass
      // is the order in which `updateElements` sees the state the rest of
      // this event's work should be derived from.
      Twoinc.getInstance().clearCompanyIfCountryStale(movedCountry);
    }
    // A re-render can empty the country with no `change` (TWO-27235); the
    // tracker tells that clear apart from this event's own repeats.
    twoincSelectWooHelper.countryDidClear(movedCountry);
    twoincSelectWooHelperShipping.countryDidClear(twoincSelectWooHelperShipping.currentCountry());

    Twoinc.getInstance().updateElements();

    // Payment-method-switch handling moved to a single namespaced, delegated
    // binding in `initialize()` (TWO-25326 bugfix) — bound once, before the
    // buyer's first click, rather than re-registered (with no `.off()`, so it
    // duplicated) on every `updated_checkout`. See that binding's own doc
    // comment for the live bug this closes.

    twoincTermChips.refresh();
    // Retries a mint that hasn't landed yet (network blip, rate limit) —
    // `primeTokens` no-ops once `tokens` is set, so this costs nothing once
    // the eager mint from `initialize()` has already succeeded. Unconditional,
    // same as `initialize()`'s own call: independent of country, unlike
    // `refresh()` right below.
    twoincSoleTrader.primeTokens();
    twoincSoleTrader.refresh();
    // Re-resolve every updated_checkout, not only a real country change —
    // same reasoning as `syncOrderCompany()` below.
    twoincSelectWooHelper.syncCompanySearchAvailability();

    // TWO-25326: called directly here, not only via
    // `toggleBusinessFields()`. `updated_checkout` fires on every
    // WooCommerce checkout AJAX refresh (shipping-method change, coupon
    // apply, quantity change), not only the payment-method/country
    // switches that call `toggleBusinessFields()`, and the server
    // re-renders a fresh, empty `.twoinc-company-search-tile-slot` on
    // every one of those refreshes.
    twoincSelectWooHelper.syncCompanySearchTileLocation();

    // Same reason as billing's `syncCompanySearchTileLocation()` above: this
    // refresh re-renders the shipping fields, so the control's host is a new
    // node and the panel that was bound to the old one is gone with it.
    twoincSelectWooHelperShipping.rebindUnlessManual();
    twoincSelectWooHelperShipping.soleTrader.primeTokens();
    twoincSelectWooHelperShipping.soleTrader.refresh();
    twoincSelectWooHelperShipping.syncCompanySearchAvailability();

    // Re-resolve on EVERY `updated_checkout`, not only a real country change
    // (TWO-40): this is also what fires when "ship to a different address?" is
    // toggled in either direction, and `syncOrderCompany()`'s own
    // `deliveryIsOrderCompanySource()` check is what drops a shipping-sourced
    // fallback the moment that box is unchecked (the DOM capture itself is
    // left alone, the same way the address mirror leaves shipping field values
    // in place — only which pair the order intent SEES changes).
    twoincCompanyCapture.syncOrderCompany();
    // Re-read here as well as on blur (TWO-26286): block checkout writes the
    // buyer's details into the classic fields with no blur to read them on,
    // so without this the representative stayed as it was at page load.
    Twoinc.getInstance().customerRepresentative = twoincDomHelper.getRepresentativeData();
    Twoinc.getInstance().getApproval();
  }

  /**
   * Handle the company manual input changes
   *
   * @param event
   */

  onCompanyManualInputBlur(event) {
    const $input = jQuery(this);

    let inputName = $input.attr("name");

    if (inputName === "company_id") {
      const typed = $input.val();
      // Only when the blur actually moved the number (TWO-25333 — see the
      // picker's select handler for why the number and the country have
      // to be written together). This is a blur, not a change: tabbing
      // through an untouched `#company_id` fires it too, and re-pinning
      // there would launder a stale pair into a consistent-looking one —
      // the number would still be the previous country's company while
      // `country_prefix` got rewritten to the new one, and
      // `clearCompanyIfCountryStale` could never fire on it again.
      // Normalised on both sides, requiring a value: `organization_number`
      // is seeded null and written from parsed JSON by the sole-trader
      // prefill, so a raw `!==` would read 123456789 as different from
      // "123456789" and re-pin on a blur that moved nothing, and a blur
      // on an empty untouched field would count as movement ("" !== null).
      const previousNumber = twoincUtilHelper.blankToEmpty(
        Twoinc.getInstance().customerCompany.organization_number
      );
      const numberMoved = twoincUtilHelper.blankToEmpty(typed) !== previousNumber;
      // Stored raw, deliberately: normalising on the way in would change
      // the organisation number this plugin POSTs on the order intent
      // (`customerCompany` goes into `buyer.company` verbatim in
      // getApproval). Every comparison against it goes through
      // `blankToEmpty` rather than trusting its shape.
      Twoinc.getInstance().customerCompany.organization_number = typed;
      if (numberMoved && twoincUtilHelper.blankToEmpty(typed)) {
        Twoinc.getInstance().customerCompany.country_prefix =
          twoincSelectWooHelper.currentCountry();
        // The capture's own pin too, so the typed number is vouched for under
        // the country it was typed under (TWO-26286).
        twoincCompanyCapture.record(twoincAddressRoles.invoice()).countryPrefix =
          twoincSelectWooHelper.currentCountry();
      }
    } else if (inputName === "billing_company_display") {
      Twoinc.getInstance().customerCompany.company_name = $input.val();
    }

    if (twoincSoleTraderLaunching()) return;
    twoincSelectWooHelper.renderCompanySummary();
    Twoinc.getInstance().getApproval();
  }

  /**
   * Handle the representative input changes
   *
   * @param event
   */

  onRepresentativeInputBlur(event) {
    const $input = jQuery(this);

    let inputName = $input.attr("name").replace("billing_", "");

    if (inputName === "phone") inputName += "_number";

    Twoinc.getInstance().customerRepresentative[inputName] = $input.val();

    if (twoincSoleTraderLaunching()) return;
    Twoinc.getInstance().getApproval();
  }

  /**
   * Handle the country input changes
   *
   * @param event
   */

  onCountryInputChange() {
    Twoinc.getInstance().syncBillingCountry();
  }

  /**
   * Bring everything that depends on the billing country back into step
   * with the field (TWO-24867). Reached only from the `change` handler on
   * #billing_country — the closest thing this checkout has to a buyer
   * gesture on the country.
   *
   * Everything destructive lives behind that gesture on purpose.
   * WooCommerce can also move the country with no `change` at all, and
   * running this from `updated_checkout` instead would destroy a country
   * and company restored together by the same re-render (TWO-25326).
   * `onUpdatedCheckout` therefore only records the country instead.
   */
  syncBillingCountry() {
    const country = twoincSelectWooHelper.currentCountry();
    const changed = twoincSelectWooHelper.countryDidChange(country);
    twoincSelectWooHelper.countryDidClear(country);

    // Unconditional, and before the guard below: this pass is idempotent
    // and the events the guard swallows are exactly the ones that just
    // re-rendered the billing fields underneath it (TWO-24867).
    twoincDomHelper.toggleBusinessFields();

    // Everything past here is destructive, so only a real country change
    // gets to run it (TWO-25326). The rest of what this handler used to
    // do on those events is already re-run by `onUpdatedCheckout`.
    if (!changed) {
      return;
    }

    const self = Twoinc.getInstance();

    // Invalidate everything already in flight under the OUTGOING country
    // (TWO-24867). Neither of these responses can be allowed to land:
    //
    //  - a company search would repopulate the picker with the previous
    //    country's register, next to a field this handler is about to clear;
    //  - an address lookup would write the previous country's registry
    //    address over the cleared address fields, and set
    //    address over the cleared fields, and mark them as registry-written.
    //
    // Both are supersession counters rather than aborts on purpose: the
    // network request may already have completed, so cancelling it is not
    // enough — the guard has to sit on the handler.
    twoincSelectWooHelper.companySearchSeq += 1;
    self.addressStateFor(twoincAddressRoles.invoice()).lookupSeq += 1;
    // The order-intent request is retired on this path too, but not from
    // here: `clearSelectedCompany()` below resets `customerCompany`
    // wholesale, so `self.getApproval()` at the end of this function finds
    // an incomplete form and retires the in-flight request through its
    // own readiness guard.
    // The panel drops whatever the outgoing country's search left in it. Focus
    // stays where it is: the buyer is in the country select.
    twoincSelectWooHelper.closeCompanySearchDropdown({ returnFocus: false });

    // Skipped entirely while sole-trader mode owns the field: this
    // rebuilds the search widget and wipes the capture pair
    // unconditionally, including a company already adopted this
    // sole-trader session and the dropdown a flight/popup wait is
    // deliberately keeping alive. `refresh()` below (sole-trader
    // availability, re-evaluated for the new country) decides whether to
    // revert instead, via `hide()`'s own `isBusy()` guard.
    if (twoincSoleTrader.mode !== "sole_trader") {
      twoincSelectWooHelper.clearSelectedCompany();
    }

    // After clearSelectedCompany, deliberately: that function resets
    // `customerCompany` to {} wholesale, so setting the country prefix
    // before it would discard it immediately and leave getApproval() below
    // running on an undefined country for the three seconds until the
    // deferred re-read inside clearSelectedCompany puts it back (TWO-24867).
    self.customerCompany.country_prefix = country;

    // Sole trader availability is per-country; re-evaluate the toggle.
    twoincSoleTrader.refresh();
    // Same for the ordinary registry search's own per-country gate.
    twoincSelectWooHelper.syncCompanySearchAvailability();

    self.getApproval();
  }

  /**
   * Handle the shipping country input change (TWO-40) — the delivery-role
   * counterpart of `onCountryInputChange`/`syncBillingCountry`.
   *
   * Never writes `customerCompany` directly: unlike billing, shipping's
   * capture only reaches the order intent through `resolveOrderCompany()`'s
   * fallback, so every effect here is "drop/re-evaluate shipping's own state,
   * then let the resolver decide what (if anything) that changes."
   */
  onShippingCountryInputChange() {
    Twoinc.getInstance().syncShippingCountry();
  }

  syncShippingCountry() {
    const helper = twoincSelectWooHelperShipping;
    const country = helper.currentCountry();
    const changed = helper.countryDidChange(country);
    helper.countryDidClear(country);

    twoincDomHelper.toggleBusinessFields();
    if (!changed) return;

    // Same invalidation as billing's own (TWO-24867): a search or sole-trader
    // availability answer for the OUTGOING shipping country must not land.
    helper.companySearchSeq += 1;
    Twoinc.getInstance().addressStateFor(twoincAddressRoles.delivery()).lookupSeq += 1;
    helper.closeCompanySearchDropdown({ returnFocus: false });

    if (helper.soleTrader.mode !== "sole_trader") {
      // Recomputes `customerCompany` itself via `write()`'s own resolver call
      // — a shipping capture leaving means the resolver may fall back to
      // nothing, or (if billing already had none) that the order intent now
      // has nothing at all.
      helper.clearSelectedCompany();
    }

    helper.soleTrader.refresh();
    helper.syncCompanySearchAvailability();
    Twoinc.getInstance().getApproval();
  }

  /**
   * Drop a captured company that belongs to a country the checkout has
   * since moved away from (TWO-25333).
   *
   * The gap this closes: `onUpdatedCheckout` records a country that moved
   * with no `change` event and deliberately does not clear the capture,
   * since those re-renders restore the country and the company together
   * (TWO-24867 / TWO-25326). But when the country really did move away
   * from the captured company, that company survives and `getApproval()`
   * posts an internally-consistent stale pair the intent check approves,
   * while the order payload pairs that `company_id` with the order's
   * actual billing country — a mismatch that reaches the Two API at order
   * creation as an opaque failure. Discriminating instead of always/never
   * clearing is what avoids reintroducing TWO-25326: in the
   * restore-together case the recorded country and the captured
   * company's own country agree by construction, so this stays silent
   * exactly where clearing would be destructive.
   *
   * Called only from `onUpdatedCheckout` — `syncBillingCountry` already
   * clears unconditionally on a real country change, which is strictly
   * stronger.
   *
   * Not grounds to clear:
   *   - No organisation number on `customerCompany` (a name with no id is
   *     not a capture, TWO-25326).
   *
   *     Known residual gap: `customerCompany` is populated from the DOM
   *     on a timer, so `#company_id` can hold a real capture while this
   *     object still holds nulls (during `initialize()`'s deferred seed,
   *     and for three seconds after `clearSelectedCompany`). A silent
   *     country move inside one of those windows is missed, and the
   *     deferred re-read then un-pins the witness via `getCompanyData()`,
   *     which reads `#billing_country` live. Benign today because
   *     `organization_number` is empty there and every downstream guard
   *     refuses on that. Closing it properly means stopping DOM re-reads
   *     from overwriting a pinned `country_prefix` — a change to
   *     `getCompanyData()`'s contract, left for its own ticket.
   *   - An unknown country on either side — same rule as the
   *     address-lookup guard and `countryDidChange`: only two countries
   *     that are both known and different are evidence of anything.
   *   - The DOM already holding a different company from the one
   *     recorded: then the record is stale, not the fields (a re-render
   *     swapped in another saved country+company pair), and clearing
   *     would destroy what the re-render just restored.
   *
   * Compared case-insensitively: `currentCountry()` upper-cases,
   * `getCompanyData()` reads `#billing_country` raw.
   *
   * @param {string} country upper-cased ISO code the checkout has moved to
   * @returns {void}
   */
  clearCompanyIfCountryStale(country) {
    const company = this.customerCompany || {};
    if (!company.organization_number) return;
    // `customerCompany` can now be a SHIPPING fallback (TWO-40,
    // `syncOrderCompany()`) — this guard's whole comparison is against
    // billing's own DOM (`#company_id`, the primary-role name field), which
    // says nothing about a shipping-sourced pair. Only act when billing is
    // actually the source; a billing country move with billing uncaptured
    // must not clear a valid shipping fallback out from under the buyer.
    if (!twoincCompanyCapture.hasPairedCapture(twoincAddressRoles.invoice())) return;

    const capturedCountry = twoincUtilHelper.blankToEmpty(company.country_prefix).toUpperCase();
    // `!country` is unreachable from the only caller today: `countryDidChange`
    // already returns false on an empty reading. Kept as the guard a
    // second caller would need.
    if (!country || !capturedCountry || capturedCountry === country) return;

    // Every comparison below goes through `blankToEmpty`: `organization_number`
    // is seeded null and written from parsed JSON by the sole-trader
    // prefill, so it is not guaranteed to be a string, while `.val()`
    // always is — an un-normalised compare would turn a type mismatch
    // into either a laundered stale pair or a destructive clear.
    const domNumber = twoincUtilHelper.blankToEmpty(jQuery("#company_id").val());
    const domName = twoincUtilHelper.blankToEmpty(twoincCompanyCapture.nameField().val());
    const recordedNumber = twoincUtilHelper.blankToEmpty(company.organization_number);
    const recordedName = twoincUtilHelper.blankToEmpty(company.company_name);

    // The DOM holds a different company than the record: both halves
    // present and both diverged. Then it is the record that is stale, not
    // the fields — a re-render swapped in another saved address, country
    // and company together — and clearing would destroy what that
    // re-render just restored.
    //
    // Requiring only the number to diverge would be fail-open: a buyer
    // typing into `#company_id` without blurring produces the same
    // divergence, and this branch would then pin the new country onto a
    // number no capture path had witnessed, next to the previous
    // company's name.
    //
    // This rule holds on WooCommerce's own re-render paths because both
    // halves of the capture pair are registered billing fields in the same
    // billing fragment, so every WC-driven re-render writes them from the
    // same vintage. One mirror moving alone is therefore evidence of
    // something other than a re-render.
    //
    // Anything else falls through to the clear, deliberately fail-closed:
    // a diverged number with an empty captured name is not trusted,
    // since taking the name from the record instead would pair company
    // A's name with company B's number and leave `isReadyApprovalCheck()`
    // refusing forever with no deferred re-read to recover it.
    //
    // Read field by field rather than through `getCompanyData()`: in
    // company-search mode that takes the name from `getCompanyName()`,
    // which reads the `checkoutInputs` sessionStorage snapshot rather
    // than the DOM, so the name would come from a different moment than
    // the number and the country. The capture pair's own name field is the
    // mirror a restore writes and the one `clearSelectedCompany` and
    // `enterManualCompanyEntry` already treat as authoritative.
    //
    // Normalising is load-bearing on ALL FOUR values, not defence in depth — an
    // earlier version of this comment claimed the name condition made the
    // recorded number's normalisation unreachable, and that was wrong twice
    // over, so each of the four now has its own test. Reachable ways a value
    // diverges from its counterpart by representation alone, while the other
    // mirror has genuinely moved:
    //
    //   - Type. `twoincSoleTrader.setCompany()` writes the organisation number
    //     straight out of parsed JSON, so the record can hold the NUMBER
    //     123456789 while `#company_id` holds the string "123456789". Add a
    //     re-render that rewrote `#billing_company` and left the plugin's own
    //     `#company_id` alone, and an un-normalised compare takes the re-sync
    //     branch and launders a GB-captured number into a self-consistent ES
    //     pair.
    //   - Whitespace, on either side. The record picks it up because the
    //     manual blur handler stores what the field holds; the DOM picks
    //     it up from a paste or a trailing space typed with no blur.
    //
    // `country_prefix: country` rather than a fresh `currentCountry()`
    // read: written as the argument so the value this pairs the company
    // with is provably the one the change was detected against.
    //
    // `company_name: domName` needs no fallback: the condition guarantees
    // `domName` is non-empty, and falling back to the record's name would
    // pair company A's name with company B's number — the two-moment
    // pair this whole function exists to prevent.
    if (domNumber && domName && domNumber !== recordedNumber && domName !== recordedName) {
      this.customerCompany = {
        company_name: domName,
        country_prefix: country,
        organization_number: domNumber
      };
      // The re-render restored this pair under `country`, so the capture's pin
      // follows it; `orderCompanyIsCrossCountry()` reads the pin (TWO-26286).
      twoincCompanyCapture.record(twoincAddressRoles.invoice()).countryPrefix = country;
      return;
    }

    // No supersession bump here, deliberately: the only caller has
    // already bumped both counters, unconditionally, on the country
    // having moved before it reaches this.
    twoincSelectWooHelper.clearSelectedCompany();

    // After clearSelectedCompany, for the reason spelled out in
    // syncBillingCountry: it resets `customerCompany` to {} wholesale, so
    // an assignment made before it is dropped and leaves getApproval() with
    // no country for the three seconds until its deferred re-read runs.
    this.customerCompany.country_prefix = country;
  }
}

let instance = null;
let isTwoincSelected = null;
jQuery(function () {
  if (window.twoinc) {
    // WooCommerce core's own payment-method radio handler fires a bare
    // `payment_method_selected` event on document.body, never
    // `update_checkout`. This gateway's buyer surcharge fee
    // (apply_cart_fee) is conditional on the chosen payment method, so
    // without an explicit recalculation trigger here the fee would
    // neither appear when switching to this gateway nor disappear when
    // switching away, until something unrelated happened to fire
    // update_checkout first.
    jQuery(document.body).on("payment_method_selected", function () {
      jQuery(document.body).trigger("update_checkout");
    });

    if (window.twoinc.enable_order_intent === "yes") {
      const initIfGatewayPresent = function () {
        if (jQuery("#payment_method_" + window.twoinc.gateway_id).length > 0) {
          // Run Twoinc code if order intent is enabled
          Twoinc.getInstance().initialize(true);
          return true;
        }
        return false;
      };
      if (!initIfGatewayPresent()) {
        // The gateway can be absent at page load yet appear later: the
        // server-side availability gate re-evaluates per order-review
        // refresh (basket total crossing the platform minimum, billing
        // country change). Re-check on every updated_checkout; and when
        // company search is enabled for other methods, wire it
        // immediately — that state exists precisely for checkouts where
        // this gateway isn't offered.
        if (
          // Admin's address-area preference, not the buyer-driven capture
          // mode — see the comment on the equivalent check in
          // toggleBusinessFields (TWO-25326).
          window.twoinc.company_search_location === "address_area"
        ) {
          Twoinc.getInstance().initialize(true);
        } else {
          const $body = jQuery(document.body);
          const retryInit = function () {
            // initialize(false): the load-time saved-input replay must not
            // run mid-session — replaying stored radio/checkbox clicks
            // TOGGLES state the buyer set after page load.
            if (jQuery("#payment_method_" + window.twoinc.gateway_id).length > 0) {
              Twoinc.getInstance().initialize(false);
              $body.off("updated_checkout", retryInit);
            }
          };
          $body.on("updated_checkout", retryInit);
        }
      }
    } else {
      // Handle initialization every time order review (right panel) is updated
      jQuery(document.body).on("updated_checkout", function () {
        // If shop defaults payment method to Twoinc, run Twoinc code
        if (twoincDomHelper.isTwoincSelected()) {
          Twoinc.getInstance().initialize(false);
          Twoinc.getInstance().onUpdatedCheckout();
        }

        // Run Twoinc code if Twoinc payment is selected
        jQuery("#payment_method_" + window.twoinc.gateway_id).on("change", function () {
          Twoinc.getInstance().initialize(false);
          Twoinc.getInstance().onUpdatedCheckout();
        });
      });

      // A buyer whose snapshot was taken with Twoinc selected gets the
      // Twoinc code and the snapshot's saved fields restored at load. The
      // restore does not re-select Twoinc (TWO-27397): the payment method
      // stays the one WooCommerce rendered from the session.
      let lastSelectedPayment = twoincDomHelper.getCheckoutInput(
        "INPUT",
        "radio",
        "payment_method"
      );
      if (
        lastSelectedPayment &&
        lastSelectedPayment.id === "payment_method_" + window.twoinc.gateway_id
      ) {
        Twoinc.getInstance().initialize(true);
      }

      // Otherwise do not run Twoinc code
    }
  }
});
