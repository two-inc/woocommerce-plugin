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
  const OTHER = "Beta Holdings B.V.";
  const STORE_KEY = { billing: "billingAddress", shipping: "shippingAddress" };

  // `change`: "edit" is the buyer's own edit reaching the store; "receiveCart"
  // is a server answer that replaces the addresses (a shipping-rate answer on
  // older WooCommerce, the cart-extensions answer from 9.5).
  // `capture`: "write" captures through the one write path; "raw" sets the
  // pair with bare assignments, as a restore not yet adopted leaves it.
  // `numberMovedTo`: a number assigned raw before the name moves, as a
  // re-render putting back a whole other company does.
  test.each([
    {
      role: "billing",
      change: "edit",
      company: OTHER,
      numberAfter: "",
      description: "billing: a retyped name takes the number with it"
    },
    {
      role: "billing",
      change: "receiveCart",
      company: OTHER,
      numberAfter: "",
      description:
        "billing: a shipping method change carrying a retyped name takes the number with it"
    },
    {
      role: "shipping",
      change: "edit",
      company: OTHER,
      numberAfter: "",
      description: "shipping: a retyped name takes the number with it"
    },
    {
      role: "shipping",
      change: "receiveCart",
      company: OTHER,
      numberAfter: "",
      description:
        "shipping: a shipping method change carrying a retyped name takes the number with it"
    },
    {
      role: "billing",
      change: "receiveCart",
      company: CAPTURED,
      numberAfter: NUMBER,
      description: "a shipping method change that leaves the name alone keeps the number"
    },
    {
      role: "billing",
      captured: " Alpha  Trading Ltd ",
      change: "receiveCart",
      company: CAPTURED,
      numberAfter: NUMBER,
      description: "the store's whitespace clean-up is the same company"
    },
    {
      role: "billing",
      change: "edit",
      company: "ALPHA TRADING LTD",
      numberAfter: NUMBER,
      description: "a change of case alone is the same company"
    },
    {
      role: "billing",
      captured: "O'Brien Trading - North...",
      change: "receiveCart",
      company: "O\u2019Brien Trading \u2013 North\u2026",
      numberAfter: NUMBER,
      description: "the store's typeset quotes, dashes and ellipsis are the same company"
    },
    {
      role: "billing",
      captured: "4x4 Parts AS",
      change: "receiveCart",
      company: "4\u00d74 Parts AS",
      numberAfter: NUMBER,
      description: "the store's typeset multiplication sign is the same company"
    },
    {
      role: "billing",
      captured: "Alpha (tm) Ltd",
      change: "receiveCart",
      company: "Alpha \u2122 Ltd",
      numberAfter: NUMBER,
      description: "the store's typeset trade mark sign is the same company"
    },
    {
      role: "billing",
      captured: 'The "Best" Shop',
      change: "receiveCart",
      company: "The \u00ab\u00a0Best\u00a0\u00bb Shop",
      numberAfter: NUMBER,
      description: "the guillemets a store in another language typesets are the same company"
    },
    {
      role: "billing",
      captured: "Blue Sky AS",
      change: "edit",
      company: "Bluesky AS",
      numberAfter: "",
      description: "a name that differs only in its spacing is another company"
    },
    {
      role: "billing",
      captured: "A+B AS",
      change: "edit",
      company: "AB AS",
      numberAfter: "",
      description: "a name that differs only in a symbol the store leaves alone is another company"
    },
    {
      role: "billing",
      capture: "raw",
      change: "edit",
      company: OTHER,
      numberAfter: NUMBER,
      description: "an untagged number is a restore's to adopt, and is left alone"
    },
    {
      role: "billing",
      numberMovedTo: "22222222",
      change: "edit",
      company: OTHER,
      numberAfter: "22222222",
      description: "a whole pair put back together is left alone"
    }
  ])(
    "$description",
    async ({
      role,
      captured = CAPTURED,
      capture = "write",
      numberMovedTo,
      change,
      company,
      numberAfter
    }) => {
      if (capture === "write") {
        ctx.capture.write(captured, NUMBER, { role: role, country: "GB" });
      } else {
        ctx.capture.nameField(role).val(captured);
        ctx.capture.numberField(role).val(NUMBER);
      }
      await settle();
      if (numberMovedTo) ctx.capture.numberField(role).val(numberMovedTo);
      const toggle = jest.spyOn(ctx.dom, "togglePaySubtitleDesc");

      store[change](STORE_KEY[role], { company: company });
      await settle();

      const order = ctx.Twoinc.getInstance().customerCompany;
      expect(ctx.capture.nameField(role).val()).toBe(company);
      expect(ctx.capture.numberField(role).val()).toBe(numberAfter);
      expect(order.organization_number).toBe(numberAfter);
      // An order company with no number is no order company at all.
      expect(order.company_name).toBe(numberAfter ? company : "");
      // With nothing captured the buyer is told a company is needed, which is
      // the prompt to search again. Not asked of a raw pair: `customerCompany`
      // holds nothing until the first sync, and the approval check that runs
      // ahead of it in `onUpdatedCheckout()` already says so.
      if (capture === "write") {
        expect(toggle.mock.calls.some((call) => call[0] === "no-company")).toBe(!numberAfter);
      }
    }
  );
});
