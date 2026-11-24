#!/usr/bin/env bash
# Integration test that drives the full Statute Cloud OAuth connect
# flow against the statute-connect mock cloud running on the same LocalWP site.
#
# Usage: bash tests/integration-cloud.sh
#
# Requires:
#   - All three plugins active (statute-seo, statute-connect, statute-seo-pro)
#   - wpp wrapper available (~/.local/bin/wpp pointing at LocalWP CLI proxy)
#   - mpmf LocalWP site running
#
# @since 1.0.0
set -e

PASS_PREFIX="\033[1;32m✓\033[0m"
FAIL_PREFIX="\033[1;31m✗\033[0m"

fail() {
    echo -e "${FAIL_PREFIX} $1"
    exit 1
}

pass() {
    echo -e "${PASS_PREFIX} $1"
}

cd "$(dirname "$0")/.."

# Step 1: ensure clean disconnected state.
wpp eval '\StatuteSeo\Plugin::get_instance(); delete_option("statute_seo_cloud_account");' >/dev/null 2>&1 || true
state=$(wpp eval 'echo (new \StatuteSeo\Cloud\CredentialStore())->is_connected() ? "true" : "false";' 2>&1 | tail -1)
[ "$state" = "false" ] || fail "Expected disconnected state, got: $state"
pass "Starts in disconnected state"

# Step 2: confirm the filter routes to the mock.
base_url=$(wpp eval 'echo apply_filters("statute_seo_cloud_base_url", "https://connect.statuteseo.com");' 2>&1 | tail -1)
[[ "$base_url" == *"statute-connect"* ]] || fail "Cloud base URL filter not pointing at mock: $base_url"
pass "statute_seo_cloud_base_url routes to mock cloud ($base_url)"

# Step 3: drive OAuth headlessly — generate a PKCE pair, ask the mock cloud
# to issue a code via its issue_code() method, then call the connector's
# handle_callback() which performs the live HTTP token exchange against the
# mock's /oauth/token endpoint. This exercises the real PKCE verification +
# token endpoint path without needing browser session cookies for the
# consent-screen auto-approve.
oauth_result=$(wpp eval '
$state = bin2hex(random_bytes(16));
$verifier = bin2hex(random_bytes(48));
$challenge = rtrim(strtr(base64_encode(hash("sha256", $verifier, true)), "+/", "-_"), "=");

// Store the verifier on the WP side (connector expects to find it on callback).
set_transient("statute_seo_oauth_verifier_".$state, $verifier, 600);

// Pre-issue an OAuth code on the mock cloud side by writing the code+challenge transient
// the /oauth/token grant_authorization_code handler reads. PKCE verification still
// runs over real HTTP against /oauth/token; only the consent screen is bypassed.
$code = bin2hex(random_bytes(32));
set_transient("sc_code_".$code, $challenge, 600);

// Exchange code for tokens via the connector — this hits the mock /oauth/token endpoint over HTTP.
$store = new \StatuteSeo\Cloud\CredentialStore();
$client = new \StatuteSeo\Cloud\OAuthClient($store);
$account = $client->handle_callback($code, $state);
if (is_wp_error($account)) {
    echo "FAIL token exchange: ".$account->get_error_code().": ".$account->get_error_message();
    exit;
}
echo "OK connected as ".$account->get_email()." plan=".$account->get_plan();
' 2>&1 | tail -1)

[[ "$oauth_result" == "OK connected"* ]] || fail "OAuth flow failed: $oauth_result"
pass "$oauth_result"

# Step 5: confirm CredentialStore reports connected.
state=$(wpp eval 'echo (new \StatuteSeo\Cloud\CredentialStore())->is_connected() ? "true" : "false";' 2>&1 | tail -1)
[ "$state" = "true" ] || fail "Expected connected state after OAuth, got: $state"
pass "CredentialStore reports connected"

# Step 6: clean up — disconnect (best-effort, never fails the test).
wpp eval '(new \StatuteSeo\Cloud\CredentialStore())->disconnect(); echo "ok";' >/dev/null 2>&1 || true
pass "Disconnected (cleanup)"

echo ""
echo -e "\033[1;32mOAUTH E2E TEST PASSED\033[0m"
exit 0
