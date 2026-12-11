/**
 * TWO-27630. On a Blocks checkout with "Use same address for billing" ticked,
 * the buyer's only company search is the delivery role's, while a reload
 * restores the remembered company into the invoice role. A later pick must
 * reach the invoice carriers too, and the order intent must never pair the
 * name Blocks mirrors into billing with an earlier company's number.
 *
 * Runs the real skin over the real controller, with a store that notifies its
 * subscribers the way wp.data does.
 */

"use strict";

const fs = require("fs");
const path = require("path");
const harness = require("./wc-harness");

const SKIN = fs.readFileSync(
  path.join(__dirname, "..", "..", "assets", "js", "blocks-checkout.js"),
  "utf8"
);

const METHOD_DATA = { title: "Business invoice", supports: ["products"] };

const ADDRESS_KEYS = [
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

const CONTROLLER_GLOBALS = [
  "twoincSelectWooHelper",
  "twoincSelectWooHelperShipping",
  "twoincCompanySearchControls",
  "twoincCompanyCapture",
  "twoincAddressRoles",
  "twoincDomHelper",
  "twoincTermsConsent",
  "Twoinc"
];

const A = { name: "Houtbewerking Friesland", number: "84299592" };
const B = { name: "HK Interieur & Design B.V.", number: "81985118" };
const COUNTRY = "NL";
/** An internally minted sole-trader number. */
const SOLE_TRADER_NUMBER = "TWO:ST1";

/** Blocks' own company rows. With billing the same as shipping, only shipping's renders. */
function buildBlocksCheckout(sameAsBilling) {
  const rows = sameAsBilling ? ["shipping"] : ["billing", "shipping"];
  document.body.innerHTML = [
    '<div class="wp-block-woocommerce-checkout">',
    rows
      .map(
        (role) =>
          '<div class="wc-block-components-text-input">' +
          '<input type="text" id="' +
          role +
          '-company" name="' +
          role +
          '-company" /></div>'
      )
      .join("\n"),
    "</div>"
  ].join("\n");
}

function blankAddress(country) {
  const values = {};
  ADDRESS_KEYS.forEach((key) => {
    values[key] = "";
  });
  values.country = country;
  return values;
}

/**
 * A cart store that hands out a new address object per change and notifies
 * its subscribers synchronously, dispatches included, as wp.data does.
 */
function installBlocksStore(country, sameAsBilling) {
  const subscribers = [];
  const registered = [];
  const state = {
    sameAsBilling: sameAsBilling,
    billingAddress: blankAddress(country),
    shippingAddress: blankAddress(country),
    totals: { total_price: "38600", total_tax: "0", currency_minor_unit: 2 }
  };
  const publish = () => subscribers.slice().forEach((fn) => fn());
  const setter = (key) => (patch) => {
    state[key] = Object.assign({}, state[key], patch);
    publish();
  };

  window.wc = {
    wcBlocksRegistry: {
      registerPaymentMethod(config) {
        registered.push(config);
      }
    },
    wcSettings: {
      getSetting: (key) => (key === "woocommerce-gateway-tillit_data" ? METHOD_DATA : null)
    },
    blocksCheckout: { extensionCartUpdate: () => Promise.resolve() }
  };
  window.wp = {
    // Effects run on render, so the tile's `onPaymentSetup` registers when it is called.
    element: { createElement: (type, props) => ({ type, props }), useEffect: (fn) => fn() },
    // Identity, so a store value that arrives entity-encoded reaches the field as it is.
    htmlEntities: { decodeEntities: (value) => value },
    data: {
      select: (store) =>
        store === "wc/store/payment"
          ? { getActivePaymentMethod: () => null }
          : store === "wc/store/checkout"
            ? { getUseShippingAsBilling: () => state.sameAsBilling }
            : {
                getCartData: () => ({}),
                getCustomerData: () => ({
                  billingAddress: state.billingAddress,
                  shippingAddress: state.shippingAddress
                }),
                getCartTotals: () => state.totals,
                hasFinishedResolution: (selector) => selector === "getCartData"
              },
      dispatch: () => ({
        setBillingAddress: setter("billingAddress"),
        setShippingAddress: setter("shippingAddress")
      }),
      subscribe: (fn, store) => {
        if (store === "wc/store/cart") subscribers.push(fn);
        return () => {};
      }
    }
  };
  window.twoincBlocksName = "woocommerce-gateway-tillit";

  return {
    /** The buyer's own edit of one role's address. */
    edit(storeKey, change) {
      setter(storeKey)(change);
    },
    /** The buyer ticks or unticks "Use same address for billing". */
    setSameAsBilling(value) {
      state.sameAsBilling = value;
    },
    /** Render the tile once, as React mounts it, running its effects. */
    mountTile() {
      registered[0].content.type({
        eventRegistration: {
          onPaymentSetup(fn) {
            state.paymentSetup = fn;
            return () => {};
          }
        },
        emitResponse: { responseTypes: { SUCCESS: "success", ERROR: "error" } }
      });
    },
    /** What Place order posts: the tile's `onPaymentSetup` answer. */
    placeOrderPayload() {
      return state.paymentSetup().meta.paymentMethodData;
    },
    /** A server answer, such as the one a shipping method change brings: new totals, addresses replaced. */
    receiveCart(storeKey, change) {
      state.totals = Object.assign({}, state.totals, { total_price: "41100" });
      state[storeKey] = Object.assign({}, state[storeKey], change);
      publish();
    }
  };
}

function publishController(ctx) {
  window.twoincSelectWooHelper = ctx.helper;
  window.twoincSelectWooHelperShipping = ctx.shippingHelper;
  window.twoincCompanySearchControls = ctx.controls;
  window.twoincCompanyCapture = ctx.capture;
  window.twoincAddressRoles = ctx.roles;
  window.twoincDomHelper = ctx.dom;
  window.Twoinc = ctx.Twoinc;
  window.twoincTermsConsent = ctx.termsConsent;
}

/** The skin's pushes and saves run on a microtask. */
function settle() {
  return Promise.resolve().then(() => Promise.resolve());
}

/** What the order intent would send, after the sync every cart update runs. */
function orderCompany(ctx) {
  ctx.capture.syncOrderCompany();
  const company = ctx.Twoinc.getInstance().customerCompany;
  return { name: company.company_name, number: company.organization_number };
}

/** The pair `process_payment()` builds from a payload: billing first, shipping as the fallback. */
function placedCompany(payload) {
  if (payload.company_id) {
    return { name: payload.company_name || payload.billing_company, number: payload.company_id };
  }
  if (payload.company_manual_entry !== "1" && payload.shipping_company_id) {
    return { name: payload.shipping_company, number: payload.shipping_company_id };
  }
  return { name: payload.billing_company || "", number: "" };
}

/** The order intent and Place order send the same number, and the same name beside it. */
function expectPathsAgree(ctx, store, description) {
  const intent = orderCompany(ctx);
  const placed = placedCompany(store.placeOrderPayload());
  expect([intent.number, description]).toEqual([placed.number, description]);
  if (placed.number) expect([intent.name, description]).toEqual([placed.name, description]);
  return placed;
}

describe("TWO-27630: a Blocks pick keeps its own number", () => {
  let ctx;
  let ajax;
  let store;

  /** Load the page the way a reload does, with `remembered` as the session's company. */
  async function loadPage(remembered, sameAsBilling, settings) {
    ctx = harness.loadTwoinc(
      Object.assign(
        {
          enable_address_lookup: "no",
          billing_company: remembered ? remembered.name : "",
          company_id: remembered ? remembered.number : "",
          company_country: remembered ? COUNTRY : ""
        },
        settings
      )
    );
    buildBlocksCheckout(sameAsBilling);
    store = installBlocksStore(COUNTRY, sameAsBilling);
    publishController(ctx);
    ajax = harness.stubAjax(ctx.$);
    // Indirect eval, as the skin's own <script> tag evaluates it.
    (0, eval)(SKIN);
    // The first store answer paints the shadow fields, the billing country among them.
    store.edit("shippingAddress", {});
    await settle();
    store.mountTile();
    await settle();
  }

  /** The buyer's pick on the visible (delivery) search, through the control's own handler. */
  async function pick(company) {
    ctx.capture.controllerFor("shipping").onPick({ id: company.name, company_id: company.number });
    await settle();
  }

  afterEach(() => {
    ajax.restore();
    harness.releasePanel(ctx.helper);
    harness.releasePanel(ctx.shippingHelper);
    ["wc", "wp", "twoincBlocksName"]
      .concat(CONTROLLER_GLOBALS)
      .forEach((key) => delete window[key]);
    document.body.innerHTML = "";
  });

  // Steps 5 to 8 of the staging repro, plus the cart updates that follow a pick.
  test.each([
    { restored: A, picked: B, then: null, description: "reload restores A, buyer picks B" },
    { restored: B, picked: A, then: null, description: "reload restores B, buyer picks A" },
    {
      restored: A,
      picked: B,
      then: (s) => s.edit("shippingAddress", { postcode: "8911 AA" }),
      description: "a postcode change after the pick keeps B"
    },
    {
      restored: A,
      picked: B,
      then: (s) => s.receiveCart("shippingAddress", {}),
      description: "a shipping method answer after the pick keeps B"
    },
    {
      restored: null,
      picked: B,
      then: (s) => s.receiveCart("shippingAddress", {}),
      description: "a fresh session's pick keeps B"
    }
  ])("$description", async ({ restored, picked, then, description }) => {
    await loadPage(restored, true);
    if (restored) {
      expect([ctx.capture.numberField("billing").val(), description]).toEqual([
        restored.number,
        description
      ]);
    }

    await pick(picked);
    if (then) {
      then(store);
      await settle();
    }

    expect([orderCompany(ctx), description]).toEqual([
      { name: picked.name, number: picked.number },
      description
    ]);
    // Place order sends the pick too, billing first, with nothing older beside it.
    const payload = store.placeOrderPayload();
    expect([[payload.billing_company, payload.company_id], description]).toEqual([
      [picked.name, picked.number],
      description
    ]);
    expectPathsAgree(ctx, store, description);
  });

  test("a delivery clear on Blocks sends no number on either path", async () => {
    await loadPage(A, true);
    await pick(B);
    ctx.capture.write("Typed Name BV", "", { role: "shipping" });
    await settle();
    const description = "a delivery clear";
    expect(expectPathsAgree(ctx, store, description).number).toBe("");
  });

  // The safety net alone: the invoice carriers are set up as the unfixed pick
  // left them, with `fieldName` written into billing the way `pull()` writes it.
  test.each([
    {
      invoice: A,
      delivery: B,
      sameAsBilling: true,
      fieldName: B.name,
      expected: { name: B.name, number: B.number },
      description: "a mirrored name takes the delivery pair captured under it"
    },
    {
      invoice: B,
      delivery: null,
      sameAsBilling: true,
      fieldName: "HK Interieur &amp; Design B.V.",
      expected: { name: "HK Interieur &amp; Design B.V.", number: B.number },
      description: "an entity-encoded name is the same company"
    },
    {
      invoice: { name: "\u00a0HK Interieur  & Design B.V.\u202f", number: B.number },
      delivery: null,
      sameAsBilling: true,
      fieldName: B.name,
      expected: { name: B.name, number: B.number },
      description: "no-break space padding on the tagged name is the same company"
    },
    {
      invoice: B,
      delivery: null,
      sameAsBilling: true,
      fieldName: "\u00a0HK\u202fInterieur & Design B.V.\u00a0",
      expected: { name: "HK\u202fInterieur & Design B.V.", number: B.number },
      description: "no-break spaces in the field are the same company"
    },
    {
      invoice: A,
      delivery: null,
      sameAsBilling: true,
      fieldName: "Typed Company BV",
      expected: { name: "", number: "" },
      description: "a hand-typed name that was never picked goes without a number"
    },
    {
      invoice: A,
      delivery: B,
      sameAsBilling: true,
      fieldName: "Typed Company BV",
      expected: { name: B.name, number: B.number },
      description: "an unpaired invoice number falls back to the delivery capture"
    },
    {
      invoice: A,
      delivery: B,
      sameAsBilling: false,
      fieldName: "Typed Company BV",
      expected: { name: B.name, number: B.number },
      description: "with a separate delivery address, an unpaired invoice falls back to it too"
    },
    {
      invoice: A,
      delivery: B,
      sameAsBilling: true,
      fieldName: A.name,
      expected: { name: A.name, number: A.number },
      description: "an untouched invoice pair is sent as it is"
    }
  ])(
    "$description",
    async ({ invoice, delivery, sameAsBilling, fieldName, expected, description }) => {
      await loadPage(null, sameAsBilling);
      const deliveryIsInvoice = ctx.roles.deliveryIsInvoice;
      // Set up without the mirror, as the unfixed write left the carriers.
      ctx.roles.deliveryIsInvoice = () => false;
      ctx.capture.write(invoice.name, invoice.number, { role: "billing", country: COUNTRY });
      if (delivery) {
        ctx.capture.write(delivery.name, delivery.number, { role: "shipping", country: COUNTRY });
      }
      ctx.roles.deliveryIsInvoice = deliveryIsInvoice;
      document.getElementById("billing_company").value = fieldName;

      expect([orderCompany(ctx), description]).toEqual([expected, description]);
      expectPathsAgree(ctx, store, description);
    }
  );

  /**
   * The buyer types a name into one role's Blocks field, without picking.
   * While "same address" is ticked, Blocks copies its own delivery form's
   * change into billing.
   */
  async function type(storeKey, name) {
    store.edit(storeKey, { company: name });
    if (storeKey === "shippingAddress" && ctx.roles.deliveryIsInvoice()) {
      store.edit("billingAddress", { company: name });
    }
    await settle();
  }

  // What Place order posts, beside what the order intent sends (TWO-27630).
  test.each([
    {
      restored: A,
      steps: async () => {
        await pick(B);
        store.setSameAsBilling(false);
        await type("billingAddress", "Typed Company BV");
      },
      posted: { company_id: "", billing_company: "Typed Company BV" },
      placed: { name: B.name, number: B.number },
      description: "pick B, untick, type C into billing: billing posts no number"
    },
    {
      restored: A,
      steps: () => pick(B),
      posted: { company_id: B.number, billing_company: B.name },
      placed: { name: B.name, number: B.number },
      description: "reload restores A, buyer picks B"
    },
    {
      restored: null,
      steps: () => type("shippingAddress", "Typed Company BV"),
      posted: { company_id: "", shipping_company_id: "" },
      placed: { name: "Typed Company BV", number: "" },
      description: "a hand-typed name that was never picked"
    },
    {
      restored: A,
      steps: () => type("shippingAddress", "Typed Company BV"),
      posted: { company_id: "", billing_company: "Typed Company BV" },
      placed: { name: "Typed Company BV", number: "" },
      description: "a name typed over a restored A posts no number"
    }
  ])("$description", async ({ restored, steps, posted, placed, description }) => {
    await loadPage(restored, true);
    await steps();

    const payload = store.placeOrderPayload();
    Object.keys(posted).forEach((key) => {
      expect([key, payload[key], description]).toEqual([key, posted[key], description]);
    });
    expect([placedCompany(payload), description]).toEqual([placed, description]);
    expectPathsAgree(ctx, store, description);
  });

  test("a ticked delivery pick is remembered once, as the picked pair", async () => {
    await loadPage(A, true, { remember_company_url: "https://shop.example.test/remember" });
    await pick(B);
    ctx.capture.flushRemember();

    const remembered = ajax.calls
      .filter((call) => call.url === "https://shop.example.test/remember")
      .map((call) => [call.settings.data.company_name, call.settings.data.company_id]);
    expect(remembered).toEqual([[B.name, B.number]]);
  });

  // Any later change to the delivery capture leaves no mismatched invoice pair.
  test.each([
    {
      change: async () => {
        store.edit("shippingAddress", { country: "BE" });
        store.edit("billingAddress", { country: "BE" });
        await settle();
        ctx.Twoinc.getInstance().onUpdatedCheckout();
        await settle();
      },
      description: "a country change after a pick"
    },
    {
      change: async () => {
        ctx.capture.controllerFor("shipping").enterManualCompanyEntry();
        await settle();
      },
      description: "manual entry on the delivery role after a pick"
    }
  ])("$description", async ({ change, description }) => {
    await loadPage(A, true);
    await pick(B);
    await change();

    const invoice = ctx.capture.controllerFor("billing").readCapturedCompany();
    const delivery = ctx.capture.controllerFor("shipping").readCapturedCompany();
    // The invoice carriers hold the delivery capture or nothing, never A.
    expect([invoice.organization_number, description]).toEqual([
      delivery.organization_number,
      description
    ]);
    const placed = expectPathsAgree(ctx, store, description);
    expect([placed.number, description]).not.toEqual([A.number, description]);
  });

  test("a sole trader adopted on the ticked delivery role leaves no mismatched pair", async () => {
    await loadPage(A, true);
    await pick(B);
    const soleTrader = ctx.capture.controllerFor("shipping").soleTrader;
    soleTrader.setMode("sole_trader");
    soleTrader.setCompany(SOLE_TRADER_NUMBER, "Jan de Vries");
    await settle();

    const description = "sole trader on the delivery role";
    const payload = store.placeOrderPayload();
    expect([[payload.billing_company, payload.company_id], description]).toEqual([
      ["Jan de Vries", SOLE_TRADER_NUMBER],
      description
    ]);
    expect(expectPathsAgree(ctx, store, description)).toEqual({
      name: "Jan de Vries",
      number: SOLE_TRADER_NUMBER
    });
  });
});

describe("TWO-27630: the classic checkout is unchanged", () => {
  let ctx;

  beforeEach(() => {
    ctx = harness.loadTwoinc({ enable_address_lookup: "no" });
    harness.buildCheckoutForm({ country: COUNTRY });
    const shipping = document.createElement("div");
    shipping.innerHTML = [
      '<select id="shipping_country"><option value="NL" selected>NL</option></select>',
      '<input type="text" id="shipping_company" />',
      '<input type="text" id="shipping_company_id" />'
    ].join("");
    document.querySelector("form").appendChild(shipping);
  });

  afterEach(() => {
    harness.releasePanel(ctx.helper);
    document.body.innerHTML = "";
  });

  test("a delivery pick leaves the invoice carriers and the order company alone", () => {
    expect(ctx.roles.deliveryIsInvoice()).toBe(false);
    ctx.capture.write(A.name, A.number, { role: "billing", country: COUNTRY });
    ctx.capture.write(B.name, B.number, { role: "shipping", country: COUNTRY });

    expect(ctx.capture.nameField("billing").val()).toBe(A.name);
    expect(ctx.capture.numberField("billing").val()).toBe(A.number);
    expect(ctx.capture.numberField("shipping").val()).toBe(B.number);
    expect(orderCompany(ctx)).toEqual({ name: A.name, number: A.number });
  });
});
