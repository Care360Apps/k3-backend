# Workforce production activation — operator runbook

**Current status: unverified, not a production approval.**

## Configuration contract

| Setting | Required for intended full rollout |
| --- | --- |
| K3_WORKFORCE_PILOT_ENABLED | true after approval and staging evidence |
| K3_WORKFORCE_LOCAL_DEMO | false |
| K3_WORKFORCE_NOTICE_APPROVED | true only after approved notice is published |
| K3_WORKFORCE_PRIVACY_NOTICE_URL | approved public HTTPS Care360 notice URL |
| K3_WORKFORCE_PRIVACY_NOTICE_VERSION | approved version, identical in server and both apps |
| K3_CAREER_WORKFLOWS | true after full recruitment workflow staging tests |
| K3_CAREER_DELETION_POLICY_APPROVED | true only after reviewed retention/deletion policy |

The owner-confirmed existing notice is `https://medic.care360hms.com/workforce-privacy.html`, version `workforce-2026-11-21-v1`. The validator accepts that exact HTTPS URL in addition to the existing Care360Apps host policy. It does not trust arbitrary pages on the medic host, nor does this allowlist entry set the approval or rollout flags. Configure the exact same URL/version in the actual deployed backend and both protected mobile release environments. Verify that the public page is accessible and the status API advertises the matching pair; a source commit or a successful signed bundle is not evidence of backend deployment or connected acceptance.

On the authorized deployment host, run `php artisan workforce:readiness` to inspect configuration and schema without changing data. A successful exit does not authorize release. Do not display environment secrets or private candidate records. Do not enable flags solely to obtain a successful check.

## Approval and release checklist

- Approve a recruitment-specific privacy notice (not the patient clinical privacy policy), including controller/contact identity, data categories, recruitment and verification purposes, lawful basis, sharing, retention, rights and complaint process.
- Publish the approved notice and verify its HTTPS URL and exact version; use the same values in both mobile release workflow variables. The signed Android workflows must explicitly enable K3_WORKFORCE_PILOT through the production config generator. The public registration status now also requires the core account/verification schema. Verify the actual deployed endpoint, not merely the flag.
- Back up the database and verify migration compatibility on isolated staging. Confirm consent fields and every recruitment/training table.
- Confirm active authorized reviewers, access boundaries, credential evidence, licence expiry, rejection/revocation and audit logging.
- Test separate candidate and employer accounts with fictional identities: registration, current consent, email review, profile and employer verification, jobs, applications, invitations, interviews, messages, recruiter delegation and offer acceptance.
- Test document access, withdrawal, privacy export and reviewed deletion; no clinical data joins or public document URLs.
- Confirm successful staging tests and operator sign-off before production flag changes. Verify `GET /api/workforce/v1/status` and the public Workforce landing page after authorized rollout.
- If a critical problem occurs, stop new applications by disabling the registration rollout flag via the approved deployment procedure; preserve data and record incident, rollback and recovery evidence. Verify existing account and consent behavior separately.

Never claim activation until deployment and real service availability are verified.

Scope: existing Care360 Workforce registration, onboarding, verification, jobs and recruitment only. No separate Talent Discovery product or new website. Preserve existing interfaces and user data. Public site changes require confirmed deployment ownership.
