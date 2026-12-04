#!/usr/bin/env bash
# Integration test of the Statute SEO abilities on a real WordPress, with
# Action Scheduler and the WordPress MCP Adapter.
#
# The PHPUnit suite runs without WordPress, so it cannot reach the core
# Abilities API routes, Action Scheduler or the MCP Adapter. This script
# does, on a site you point it at:
#
#   1. the /wp-abilities/v1 list of the statute-seo category for an
#      administrator and an editor;
#   2. /run allowed and denied for a read ability (get-site-overview) and
#      write abilities (update-post-seo, create-redirect), and their agent
#      log rows;
#   3. a site audit and a bulk audit started through /run, run through
#      Action Scheduler, and read back complete with get-job-status, which
#      also refuses another user and a starter who lost the capability;
#   4. over MCP (STDIO), the default server's discover-abilities lists the
#      Statute SEO abilities and execute-ability runs get-site-overview.
#
# Nothing calls Statute Cloud. The script changes the site and cleans
# nothing up: it switches on the AI Agent Access, Site Auditor and
# Redirections modules, creates two users (abilities-editor,
# abilities-subscriber) and a post, and on each run adds a redirect from
# /abilities-integration-check-<time>, changes the post's description,
# replaces the site audit results and adds agent log rows. Run it only on a
# throwaway test site; WP must name it, there is no default.
#
# Usage:
#   WP="wp --path=/path/to/wordpress" bash tests/integration-abilities.sh
#   WP="wpp --site=<name>" bash tests/integration-abilities.sh
#
# Requires: Statute SEO and the MCP Adapter plugin active, WordPress 6.9 or
# later, php and python3 on the PATH.
#
# @since 1.0.0
# shellcheck disable=SC2086 # WP_CMD holds the command and its arguments.
set -euo pipefail

WP_CMD=${WP:?Set WP to the wp-cli command of a test site, for example WP="wp --path=/path/to/wordpress"}

cd "$(dirname "$0")/.."
CHECK="$PWD/tests/integration-abilities.php"

$WP_CMD eval-file "$CHECK" setup
$WP_CMD eval-file "$CHECK" check

echo "MCP (STDIO, default server)"
$WP_CMD plugin is-active mcp-adapter || { echo "FAIL the MCP Adapter plugin is not active"; exit 1; }
ADMIN=$($WP_CMD user list --role=administrator --field=user_login --number=1)

printf '%s\n' \
    '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-06-18","capabilities":{},"clientInfo":{"name":"statute-seo-integration","version":"1.0.0"}}}' \
    '{"jsonrpc":"2.0","method":"notifications/initialized"}' \
    '{"jsonrpc":"2.0","id":2,"method":"tools/list"}' \
    '{"jsonrpc":"2.0","id":3,"method":"tools/call","params":{"name":"mcp-adapter-discover-abilities","arguments":{}}}' \
    '{"jsonrpc":"2.0","id":4,"method":"tools/call","params":{"name":"mcp-adapter-execute-ability","arguments":{"ability_name":"statute-seo/get-site-overview","parameters":{}}}}' \
    | $WP_CMD mcp-adapter serve --server=mcp-adapter-default-server --user="$ADMIN" 2>/dev/null \
    | python3 -c '
import json, sys

answers = {}
for line in sys.stdin:
    line = line.strip()
    if line.startswith("{"):
        message = json.loads(line)
        if "id" in message:
            answers[message["id"]] = message

def content(answer):
    result = answer.get("result", {})
    if "structuredContent" in result:
        return result["structuredContent"]
    return json.loads(result["content"][0]["text"])

failures = 0
def check(passed, label, detail=None):
    global failures
    print(("PASS " if passed else "FAIL ") + label + ("" if passed or detail is None else " :: " + json.dumps(detail)[:500]))
    failures += 0 if passed else 1

tools = [tool["name"] for tool in answers.get(2, {}).get("result", {}).get("tools", [])]
check("mcp-adapter-discover-abilities" in tools and "mcp-adapter-execute-ability" in tools, "tools/list has discover-abilities and execute-ability: " + ", ".join(tools))

found = [ability["name"] for ability in content(answers[3]).get("abilities", []) if ability["name"].startswith("statute-seo/")]
check(len(found) > 0 and "statute-seo/get-site-overview" in found, "discover-abilities lists %d statute-seo abilities, get-site-overview among them" % len(found), answers.get(3))

run = content(answers[4])
data = run.get("data", {})
check(run.get("success") is True and "authority_score" in data, "execute-ability ran statute-seo/get-site-overview: authority_score %s, published_posts %s" % (data.get("authority_score"), data.get("published_posts")), answers.get(4))

sys.exit(1 if failures else 0)
'
echo "Success: MCP checks passed."
