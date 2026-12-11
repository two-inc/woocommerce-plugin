/**
 * TWO-27630. On a Blocks checkout the company name reaches the controller
 * from the cart store, not from a buyer event on the field it reads: the skin
 * copies the store's company into its hidden name carrier with a bare
 * assignment. A captured organisation number must not outlive the name it was
 * captured for on that path either, or the order intent pairs one company's
 * name with another company's number.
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

/** Blocks' own company rows, which `mount()` anchors the control onto. */
function buildBlocksCheckout() {
  document.body.innerHTML = [
    '<div class="wp-block-woocommerce-checkout">',
    '  <div class="wc-block-components-text-input">',
    '    <input type="text" id="billing-company" name="billing-company" />',
    "  </div>",
    '  <div class="wc-block-components-text-input">',
    '    <input type="text" id="shipping-company" name="shipping-company" />',
    "  </div>",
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
function installBlocksStore(country) {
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
    htmlEntities: { decodeEntities: (value) => value },
    data: {
      select: (store) =>
        store === "wc/store/payment"
          ? { getActivePaymentMethod: () => null }
          : store === "wc/store/checkout"
            ? { getUseShippingAsBilling: () => false }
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

describe("TWO-27630: a Blocks company name never leaves with another company's number", () => {
  let ctx;
  let ajax;
  let store;

  beforeEach(() => {
    ctx = harness.loadTwoinc({ enable_address_lookup: "no" });
    buildBlocksCheckout();
    store = installBlocksStore("GB");
    publishController(ctx);
    ajax = harness.stubAjax(ctx.$);
    // Indirect eval, as the skin's own <script> tag evaluates it.
    (0, eval)(SKIN);
  });

  afterEach(() => {
    ajax.restore();
    harness.releasePanel(ctx.helper);
    harness.releasePanel(ctx.shippingHelper);
    ["wc", "wp", "twoincBlocksName"]
      .concat(CONTROLLER_GLOBALS)
      .forEach((key) => delete window[key]);
    document.body.innerHTML = "";
  });

  const CAPTURED = "Alpha Trading Ltd";
  const NUMBER = "11111111";

  test.each([
    {
      role: "billing",
      storeKey: "billingAddress",
      captured: CAPTURED,
      change: "edit",
      company: "Beta Holdings B.V.",
      numberAfter: "",
      description: "billing: a retyped name takes the number with it"
    },
    {
      role: "billing",
      storeKey: "billingAddress",
      captured: CAPTURED,
      change: "receiveCart",
      company: "Beta Holdings B.V.",
      numberAfter: "",
      description:
        "billing: a shipping method change carrying a retyped name takes the number with it"
    },
    {
      role: "billing",
      storeKey: "billingAddress",
      captured: CAPTURED,
      change: "receiveCart",
      company: CAPTURED,
      numberAfter: NUMBER,
      description: "billing: a shipping method change that leaves the name alone keeps the number"
    },
    {
      role: "billing",
      storeKey: "billingAddress",
      captured: " Alpha  Trading Ltd ",
      change: "receiveCart",
      company: CAPTURED,
      numberAfter: NUMBER,
      description: "billing: the store's own whitespace clean-up is the same company"
    },
    {
      role: "billing",
      storeKey: "billingAddress",
      captured: CAPTURED,
      change: "edit",
      company: "ALPHA TRADING LTD",
      numberAfter: NUMBER,
      description: "billing: a change of case alone is the same company"
    },
    {
      role: "shipping",
      storeKey: "shippingAddress",
      captured: CAPTURED,
      change: "edit",
      company: "Beta Holdings B.V.",
      numberAfter: "",
      description: "shipping: a retyped name takes the number with it"
    },
    {
      role: "shipping",
      storeKey: "shippingAddress",
      captured: CAPTURED,
      change: "receiveCart",
      company: "Beta Holdings B.V.",
      numberAfter: "",
      description:
        "shipping: a shipping method change carrying a retyped name takes the number with it"
    }
  ])("$description", async ({ role, storeKey, captured, change, company, numberAfter }) => {
    ctx.capture.write(captured, NUMBER, { role: role, country: "GB" });
    await settle();
    expect(ctx.capture.numberField(role).val()).toBe(NUMBER);
    const toggle = jest.spyOn(ctx.dom, "togglePaySubtitleDesc");

    store[change](storeKey, { company: company });
    await settle();

    const order = ctx.Twoinc.getInstance().customerCompany;
    expect(ctx.capture.nameField(role).val()).toBe(company);
    expect(ctx.capture.numberField(role).val()).toBe(numberAfter);
    expect(order.organization_number).toBe(numberAfter);
    // An order company with no number is no order company at all.
    expect(order.company_name).toBe(numberAfter ? company : "");
    // With nothing captured the buyer is told a company is needed, which is
    // the prompt to search again.
    expect(toggle.mock.calls.some((call) => call[0] === "no-company")).toBe(!numberAfter);
  });
});
