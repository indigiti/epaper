# ePaper production hardening acceptance plan

Scope: cw-epaper, both deployable layouts. Platform is a separate product.
Do not merge or deploy solely because static source tests pass.

## Initial changes
- Atomic Redis rate counter + TTL repair; authentication, OTP and temporary device creation deny if a shared counter is unavailable. Redis is now required for these entry points (even when deliberately disabled). Existing sessions and non-authenticated public reads are not intentionally disabled. Non-authentication callers retain a session fallback, which is not a security boundary.
- Existing assets with a Build metadata revision are eligible for immutable cache; unversioned URLs must revalidate. Validate Apache, Nginx/Varnish and CDN behavior on staging because upstream rules may override .htaccess.
- No schema, configuration, storage or Platform changes. Do not rotate existing customer credentials in source.

## Required release stages
| Gate | Evidence required |
| --- | --- |
| Security | Cross-tenant denial (HTML/API/media/offline), role matrix, CSRF, auth brute-force/OTP abuse across cookies, dependency and secret scan; review Platform access error fallback and CSP inline scripts |
| HTTP/cache | Inspect bare and revisioned asset response headers, service worker, private/admin/media cache rules and tenant suspension invalidation, including actual edge cache |
| Database | EXPLAIN slow queries against disposable representative data; index/migration/rollback review |
| Publishing | Oversized/malformed PDF rejection, resource limits, duplicate/retry idempotency, worker crash recovery, clipping/OCR authorization and queue backlog |
| Reader/PWA | Chromium/Firefox/WebKit and real mobile, accessibility, page navigation, offline isolation/logout/revocation |
| Performance | Record cold/warm public response p50/p95, cache hit ratio, concurrency and mobile LCP/INP/CLS; targets LCP <=2.5s, INP <=200ms, CLS <=0.1 at p75, not measured claims |
| Operations | Readiness, worker/Redis/DB/disk alerts, safe log retention, evidence of backup restoration, RPO/RTO agreed with owner |
| Release | Root/codebase parity, source security guard, CI, verified checksum/build manifest, staged smoke and rollback rehearsal |

## Acceptance for this PR
- Contract test: php tests/production-hardening-contract.php (also codebase copy).
- Test with actual Redis and fresh browser sessions: request limit+1 within window, verify denial, positive TTL, recovery after expiry, repair previously TTL-less counter, and deny login/OTP/device creation when Redis is disconnected. Restore Redis and verify authentication recovers. Use disposable staging accounts; do not interrupt shared production Redis.
- Confirm bare static URL revalidates; Build revision URL returns immutable; missing asset and private media are not publicly cacheable; service worker remains no-store. Check through actual proxy/CDN.
- Existing open feature/refactor PRs should be reconciled after hardening, not merged indiscriminately. No production deployment until staging evidence is recorded.
