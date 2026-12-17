/**
 * TWO-27751. A company id that is no organisation number, such as the company
 * name a merchant typed into the "Billing company ID" profile field, is never
 * restored or sent. The buyer picks their company instead, as when none is known.
 */

"use strict";

const harness = require("./wc-harness");

const NAME = "Examplebakery";

function buildForm() {
  document.body.innerHTML = [
    '<form name="checkout" class="checkout woocommerce-checkout">',
    '  <select id="billing_country" name="billing_country">',
    '    <option value="NL" selected>Netherlands</option>',
    "  </select>",
    '  <input type="text" id="billing_first_name" name="billing_first_name" value="" />',
    '  <input type="text" id="billing_last_name" name="billing_last_name" value="" />',
    '  <input type="text" id="billing_email" name="billing_email" value="" />',
    '  <input type="text" id="billing_phone" name="billing_phone" value="" />',
    '  <input type="text" id="billing_company" name="billing_company" value="" />',
    '  <input type="text" id="billing_company_display" name="billing_company_display" value="" />',
    '  <input type="text" id="company_id" name="company_id" value="" />',
    "</form>"
  ].join("\n");
}

describe("the organisation-number candidate rule", () => {
  let ctx;

  beforeEach(() => {
    ctx = harness.loadTwoinc({ enable_order_intent: "yes", enable_address_lookup: "no" });
  });

  afterEach(() => {
    document.body.innerHTML = "";
  });

  test.each([
    ["Example Trading Ltd", "Other Name", false, "a company name is rejected"],
    ["Examplebakery", "Examplebakery", false, "a one-word company name is rejected"],
    ["Examplebakery", "Examplebakery BV", false, "a word with no digit is rejected"],
    ["12345678", "Example BV", true, "a NL KVK number is kept"],
    ["123456789", "Example AS", true, "a NO organisation number is kept"],
    ["SC123456", "Example Ltd", true, "a GB company number is kept"],
    ["HRB 12345", "Example GmbH", true, "a DE register number is kept"],
    ["TWO:abc", "Example", true, "a TWO: identifier is kept"],
    ["two:abc", "Example", true, "a lower-case two: identifier is kept"],
    ["", "Example", false, "empty is rejected"],
    ["   ", "Example", false, "whitespace only is rejected"],
    [undefined, "Example", false, "no value is rejected"],
    ["12345678", "12345678", false, "digits equal to the company name are rejected"],
    [" 12345678 ", "12345678", false, "digits equal to the name after trimming are rejected"],
    ["Ab12345", "AB12345", false, "the name comparison ignores case"]
  ])("%s beside %s -> %s (%s)", (candidate, name, expected) => {
    expect(ctx.util.isUsableOrgNumberCandidate(candidate, name)).toBe(expected);
  });
});

describe("TWO-27751: a company name held as the company id is not restored or sent", () => {
  let ctx;
  let $;
  let ajax;
  let instance;

  beforeEach(() => {
    jest.useFakeTimers();
    ctx = harness.loadTwoinc({ enable_order_intent: "yes", enable_address_lookup: "no" });
    $ = ctx.$;
    buildForm();
    instance = ctx.Twoinc.getInstance();
    ctx.helper.countryDidChange("NL");
    instance.customerRepresentative = {
      email: "buyer@example.test",
      first_name: "Ada",
      last_name: "Lovelace",
      phone_number: "+31600000000"
    };
    ajax = harness.stubAjax($);
  });

  afterEach(() => {
    ajax.restore();
    harness.releasePanel(ctx.helper);
    jest.clearAllTimers();
    jest.useRealTimers();
    document.body.innerHTML = "";
  });

  function sentNumbers() {
    return ajax.calls
      .filter((call) => /two_order_intent/.test(call.url))
      .map((call) => JSON.parse(harness.requestParams(call).get("intent")))
      .map((intent) => intent.buyer.company.organization_number);
  }

  function tick() {
    jest.advanceTimersByTime(1000);
  }

  test.each([
    [NAME, "", "the profile's company name is not restored"],
    ["12345678", "12345678", "control: a real profile number is restored and sent"]
  ])("profile company id %s -> #company_id '%s' (%s)", (profileId, expected) => {
    Object.assign(window.twoinc, {
      billing_company: NAME,
      company_id: profileId,
      company_country: "NL"
    });
    ctx.helper.attach();

    ctx.dom.loadUserMetaInputs();
    instance.getApproval();
    tick();

    expect($("#company_id").val()).toBe(expected);
    expect(sentNumbers()).toEqual(expected ? [expected] : []);
  });

  test("a company name WooCommerce rendered into #company_id is cleared, not sent", () => {
    $("#company_id").val(NAME);
    $("#billing_company").val(NAME);

    ctx.dom.restoreCapturedCompany();
    instance.getApproval();
    tick();

    expect($("#company_id").val()).toBe("");
    expect(sentNumbers()).toEqual([]);
  });
});
