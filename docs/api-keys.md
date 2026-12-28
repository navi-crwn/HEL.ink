# API keys

A person makes API keys (`hlk_…`) in one place, the hub: Settings → API keys. Each key names what it may do (its scopes). The keys are for every app of the family that has an API; `hop.api_docs` in `config/hop.php` lists those apps.

## Limits

Set in the `.env` of the hub **and** of every app that accepts keys. Use the same values everywhere: the hub states them in Settings and on `/api-docs`, and each app counts for itself.

| Setting | Default | Meaning |
| --- | --- | --- |
| `HOP_API_MAX_KEYS` | 10 | Keys an account can have at a time. Expired keys and keys an app made for itself do not count. Somebody who has more keeps them and cannot add one until there is room. |
| `HOP_API_PER_MINUTE`, `HOP_API_PER_HOUR` | 60, 600 | Requests of one account in one app, all its keys together. |
| `HOP_API_WRITES_PER_MINUTE`, `HOP_API_WRITES_PER_HOUR` | 30, 300 | The part of those that may create, change or delete something. |

Two limits have no setting: an account can make 10 new keys an hour, and requests with a wrong or missing key are refused with 429 after 30 a minute per IP address.

`api_tokens.service` holds the slug of an app that made a key for itself (BioHop makes one to work with LinkHop). Settings lists those keys apart, and they have a request limit of their own.

## How an app checks a key

LinkHop shares the hub's database and checks keys there, with the `hop.token` middleware of the `hop/auth` package.

An app with its own database asks the hub. The request is signed like every other call of the HOP App Protocol; no capability is needed.

```http
POST /api/hop/tokens/introspect
{"token_hash": "<SHA-256 of the key, lowercase hex>"}
```

The key itself never leaves the app, and neither side writes the hash to a log. A key that works there:

```json
{
  "active": true,
  "token": {"id": "12", "name": "ShareX", "scopes": ["pixel:upload"], "expires_at": null, "service": null},
  "account": {"sub": "1", "hop_id": "1", "username": "ayu", "status": "active", "admin": false},
  "limits": {"per_minute": 60, "per_hour": 600, "writes_per_minute": 30, "writes_per_hour": 300, "key_per_hour": null}
}
```

- `scopes` holds only the scopes of the app that asks (`pixel:…` for PixelHop).
- `account` has the fields of the hop profile (shortened above). `mfa` is always false: a key says nothing about a second factor.
- `key_per_hour` is the lower limit some keys have, or null.

A key that does not work there: `{"active": false, "reason": "unknown"}`, or `expired`, `suspended`, `scope` (no scope of the app that asks). A key from before scopes existed is `scope` for every app but LinkHop.

Other answers: 422 for something that is not a hash, 429 with `Retry-After` after 600 questions a minute from one app. Remember a yes for at most 60 seconds and a no for at most 30.

## When a key stops working

The hub sends the account event `api_tokens.revoked` to every app with the `events` capability:

```json
{"sub": "1", "hop_id": "1", "token_hashes": ["<SHA-256 of the key>"]}
```

An empty `token_hashes` means every key of the account. It is sent when a person revokes a key, when an admin revokes the keys of an account or suspends it, when the account is deleted, and when an unverified account is taken over by the owner of its address. An app that remembers keys forgets them on this event. An app that does not know the event answers that it ignored it.

The hub repeats the event for about eight hours when an app does not answer, and after that every day until the app accepts it.

A key that reaches its end date causes no event: `expires_at` is in the answer above.

## Links from an app

`/settings?scopes=pixel:upload#api` opens the form with that scope chosen. Several scopes are separated by commas; scopes the hub does not offer are left out.
