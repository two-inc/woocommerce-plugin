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
  "Twoinc"
];

const A = { name: "Houtbewerking Friesland", number: "84299592" };
const B = { name: "HK Interieur & Design B.V.", number: "81985118" };
const COUNTRY = "NL";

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
  const state = {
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
    wcBlocksRegistry: { registerPaymentMethod() {} },
    wcSettings: {
      getSetting: (key) => (key === "woocommerce-gateway-tillit_data" ? METHOD_DATA : null)
    },
    blocksCheckout: { extensionCartUpdate: () => Promise.resolve() }
  };
  window.wp = {
    element: { createElement: () => null, useEffect: () => {} },
    // Identity, so a store value that arrives entity-encoded reaches the field as it is.
    htmlEntities: { decodeEntities: (value) => value },
    data: {
      select: (store) =>
        store === "wc/store/payment"
          ? { getActivePaymentMethod: () => null }
          : store === "wc/store/checkout"
            ? { getUseShippingAsBilling: () => sameAsBilling }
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

describe("TWO-27630: a Blocks pick keeps its own number", () => {
  let ctx;
  let ajax;
  let store;

  /** Load the page the way a reload does, with `remembered` as the session's company. */
  async function loadPage(remembered, sameAsBilling) {
    ctx = harness.loadTwoinc({
      enable_address_lookup: "no",
      billing_company: remembered ? remembered.name : "",
      company_id: remembered ? remembered.number : "",
      company_country: remembered ? COUNTRY : ""
    });
    buildBlocksCheckout(sameAsBilling);
    store = installBlocksStore(COUNTRY, sameAsBilling);
    publishController(ctx);
    ajax = harness.stubAjax(ctx.$);
    // Indirect eval, as the skin's own <script> tag evaluates it.
    (0, eval)(SKIN);
    // The first store answer paints the shadow fields, the billing country among them.
    store.edit("shippingAddress", {});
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
    // The invoice carriers hold the pick too, so nothing older is left to pair with.
    expect([ctx.capture.numberField("billing").val(), description]).toEqual([
      picked.number,
      description
    ]);
  });

  test("a delivery clear on Blocks clears the invoice carriers too", async () => {
    await loadPage(A, true);
    await pick(B);
    ctx.capture.write("Typed Name BV", "", { role: "shipping" });
    await settle();
    expect(ctx.capture.numberField("billing").val()).toBe("");
    expect(orderCompany(ctx).number).toBe("");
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
      delivery: { name: "HK Interieur &amp; Design B.V.", number: B.number },
      sameAsBilling: true,
      fieldName: B.name,
      expected: { name: B.name, number: B.number },
      description: "the delivery pair matches across entity encoding"
    },
    {
      invoice: A,
      delivery: null,
      sameAsBilling: true,
      fieldName: "Typed Company BV",
      expected: { name: "Typed Company BV", number: "" },
      description: "a hand-typed name that was never picked goes without a number"
    },
    {
      invoice: A,
      delivery: B,
      sameAsBilling: true,
      fieldName: "Typed Company BV",
      expected: { name: "Typed Company BV", number: "" },
      description: "a typed name matching neither pair goes without a number"
    },
    {
      invoice: A,
      delivery: B,
      sameAsBilling: false,
      fieldName: B.name,
      expected: { name: B.name, number: "" },
      description: "a separate delivery address never lends billing its number"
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
    }
  );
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
