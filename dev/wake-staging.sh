#!/usr/bin/env bash
# dev/wake-staging.sh: get Two staging answering before the e2e legs start
# (PLAT-3299).
#
# The credit decision behind an order intent reads a feature store that staging
# shuts down when idle and that takes about 2 minutes to start. The shop gives
# an order intent 30s, so legs that start against a sleeping store fail.
#
# Only a credit decision reaches the store, so this asks for one: an order
# intent for the buyer the suite uses. An intent is a credit check, not an
# order. While the store starts, Two still answers 201, but only after its own
# retries (22s or more, against about 5s when awake), so an answer counts only
# when it is quick and approves the buyer.
#
# It never fails the run. If staging does not answer in time it warns and the
# legs run anyway, so the tests, not this script, decide the result. A 4xx is
# this request's own fault and would repeat, so it stops the wait at once.
#
# Needs MERCHANT_API_KEY. Prints statuses and timings only, never the key, the
# request or the response.
set -euo pipefail

: "${MERCHANT_API_KEY:?MERCHANT_API_KEY is not set}"
api=${TWO_API_BASE_URL:-https://api.staging.two.inc}
budget=${WAKE_BUDGET_SECONDS:-300}
quick=${WAKE_QUICK_SECONDS:-15}
run=${GITHUB_RUN_ID:-local-$(date +%s)}-${GITHUB_RUN_ATTEMPT:-1}

intent='{
  "merchant_id": "06fad246-f305-47a2-8a25-1c7e0bcf02d5",
  "merchant_short_name": "demostoregb",
  "currency": "GBP",
  "net_amount": "100.00",
  "tax_amount": "20.00",
  "gross_amount": "120.00",
  "buyer": {
    "company": {
      "company_name": "RESTAURANT 53 LTD",
      "country_prefix": "GB",
      "organization_number": "15717462"
    },
    "representative": {
      "email": "bot@two.inc",
      "first_name": "E2E",
      "last_name": "Buyer",
      "phone_number": "+447777777777"
    }
  },
  "line_items": [
    {
      "name": "E2E staging wake-up",
      "description": "",
      "type": "PHYSICAL",
      "quantity": 1,
      "quantity_unit": "item",
      "unit_price": "100.00",
      "net_amount": "100.00",
      "discount_amount": "0.00",
      "tax_amount": "20.00",
      "tax_class_name": "VAT",
      "tax_rate": "0.20",
      "gross_amount": "120.00"
    }
  ]
}'

body=$(mktemp)
trap 'rm -f "$body"' EXIT

for ((try = 1; (left = budget - SECONDS) > 0; try++)); do
    : >"$body"
    # The key goes in through a file descriptor, so it is never in curl's
    # arguments. Each try has its own Idempotency-Key, so none is answered from an
    # earlier one's stored response.
    read -r status took < <(
        curl -s -o "$body" -w '%{http_code} %{time_total}\n' \
            --max-time "$left" \
            -H @<(printf 'X-API-Key: %s\n' "$MERCHANT_API_KEY") \
            -H 'Content-Type: application/json' \
            -H "Idempotency-Key: e2e-wake-$run-$try" \
            --data "$intent" "$api/v1/order_intent" || true
    ) || true
    approved=$(jq -r '.approved // false' "$body" 2>/dev/null) || approved=unreadable
    echo "Try $try: HTTP $status in ${took}s, approved: $approved"

    case $status in
        2??)
            if [ "$approved" = true ] && [ "${took%.*}" -lt "$quick" ]; then
                echo "Two staging is awake after ${SECONDS}s."
                exit 0
            fi
            ;;
        408 | 429) ;;
        4??)
            echo "::warning title=Staging wake-up refused::Two staging answered the wake-up order intent with HTTP $status, so the e2e legs start without knowing whether it is awake."
            exit 0
            ;;
    esac
    sleep 5
done

echo "::warning title=Staging did not wake::Two staging gave no quick approval of an order intent within ${budget}s. The e2e legs run anyway; a leg that fails at checkout with 'Two is not available for this order' is probably this."
