# Set a translation source once through the API

## Change identity and permission

On 1 January 2027 the maintainer explicitly approved Codex changing
`admin/src/Model/Language_translationModel.php` for API creation and immutable
updates in the task for [MCP issue 46](https://github.com/joomengine/mcp_component/issues/46).
This is the only protected path. The administrator XML, the site form and the
compiler's default treatment of disabled fields stay unchanged.

## Purpose and affected paths

Joomla validates the administrator form on API writes. Its disabled source
rejects both a newly supplied string and the stored value that Joomla fills
in before a partial update. Only the Language Translation view needs this
policy. A compiler-wide change would affect unrelated disabled controls.

Created this record and the browser spec below. All other paths listed here
are modified. No files are moved, renamed or deleted.

- `admin/src/Model/Language_translationModel.php` exposes the API policy and
  adjusts `getForm()` after native ACL setup. Only a new API POST accepts and
  requires source text. The original safe HTML filter still runs. Existing
  items exclude the field from validation and binding, even if a client sends it.
- `api/src/Controller/Language_translationsController.php` advertises
  `X-JCB-Translation-Source: create` on collection reads for identities with
  the same access and create rights as the item controller. The item
  controller still authorizes each POST. Clients can distinguish an older
  installation without probing it with a mutation.
- `libraries/vendor_jcb/tests/gui/specs/language_translation.spec.js` opens
  the generated edit form for an owned row, checks its exact source is still
  disabled and read-only, and cancels the edit.
- `CHANGELOG.md` and `changelog.xml` describe the API correction in the
  current development entry.
- `docs/graphical-user-interface-changes/2027-01-01-language-translation-api-source.md`
  records the scope, tests and regeneration work.

## Impact and verification

No visual, keyboard, accessibility or layout changes are intended. No other
generated component acquires this policy. The installed Chromium test covers
the unchanged administrator controls. The linked MCP integration fixtures
exercise the actual Joomla API and SQL persistence, including ordinary users,
creation, immutable edits and removal. The TypeScript fixture checks collection
discovery and the client lifecycle. See the linked PR checks for hosted results.

## Risks and rollback

A proxy stripping the capability header leaves older-client protection in place.
Reverting the model and collection controller together and refreshing the
client catalogue restores the old behavior without a database migration.
Existing rows need no rewriting.

## Authoritative JCB source reconciliation

| Repository path | Authoritative source | Transfer required | Status | Owner and next action |
| --- | --- | --- | --- | --- |
| `admin/src/Model/Language_translationModel.php` | Language Translation admin view, source field GUID `c2f5d193-ef76-422b-aae5-421cd0a4b22b` | Yes | Pending source identification | JCB maintainer to locate the view record and preserve its current hook when merging the API branch into `add_php_getform` / `php_getform` and the constant into the model class customization. |

Also transfer the collection header to the maintained Language Translations
list controller customization. The authoritative view records are absent from
this checkout. Before the next self-build, compare both regenerated methods
and the policy constant and rerun the installed tests. Source transfer and
self-compilation remain pending.

## Local results

On Joomla 6.2.1, PHP 8.4.27 and MariaDB 11.8, the unmodified JCB 6.2.1
package reproduced HTTP 500. Installing this tree with Joomla's installer
gave HTTP 200 on creation. The direct HTTP regression passed 37 checks
including a 403 without create rights, a 400 without valid source text,
independent SQL inspection, a refused source replacement during a valid
translation edit, trash, delete and restoration of the fixture ACLs.
Both changed PHP files passed syntax checks. The changelog parses and the
browser spec passes its JavaScript syntax check. Hosted browser and unit
results are recorded on the PR.

## Hosted follow-up

[The GUI workflow](https://github.com/extension-builder/joomla/actions/runs/53121630871)
passed, including the new administrator form test. The first unit matrix
stopped during the locked dependency audit. The only additional file modified,
`libraries/vendor_jcb/tests/composer.lock`, updates the test dependency
PHPMailer from 7.4.1 to 7.5.3 for GHSA-p23h-7qxh-jj2j. Composer validation and
the locked audit passed locally. No installed component dependency changed.
