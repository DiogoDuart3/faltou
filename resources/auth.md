# Faltou auth.md

AI agents can read Portuguese community outage counts without creating a user account.
For a single locality use GET https://faltou.pt/api/summary?locality=Lisboa.
MCP and A2A also work without credentials.

## Agent registration

Agents can register anonymously using the following self-contained agent_auth metadata.
The register_uri issues a temporary bearer token directly. There is no account to claim.

```json
{
  "agent_auth": {
    "skill": "https://faltou.pt/auth.md",
    "register_uri": "https://faltou.pt/api/agent/register",
    "identity_types_supported": ["anonymous"],
    "anonymous": {
      "credential_types_supported": ["access_token"]
    }
  }
}
```

The only supported registration method is anonymous. A short-lived credential enables
batch queries for up to five localities. No email, password or user identity is needed.

POST https://faltou.pt/api/agent/register with Content-Type application/json and this body

```json
{"type":"anonymous","scope":"summaries:read"}
```

The response contains an access_token, token_type Bearer and expires_in of 900 seconds.
Keep the credential in memory. Never include it in a URL, log or conversation.

## Use the credential

POST https://faltou.pt/api/agent/summaries with these headers and a JSON body

```http
Authorization: Bearer <access_token>
Content-Type: application/json

{"localities":["Lisboa","Porto"]}
```

Use the token only at this origin. Discard it after use. On HTTP 401 register again once.
On HTTP 429 wait for Retry-After. The credential grants read-only access to aggregate
counts for the past 24 hours. It cannot publish reports or access private data.
Zero reports do not establish service availability.
