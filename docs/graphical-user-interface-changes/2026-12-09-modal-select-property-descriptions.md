# Clarify the ModalSelect property descriptions

## Change identity

- **Date first changed** 2026-12-09
- **Implementer** Codex
- **Pull request** [extension-builder/joomla #80](https://github.com/extension-builder/joomla/pull/80)
- **Status** Ready for review

## Explicit permission

The maintainer's follow-up on the ModalSelect cascade work requests shorter, clearer descriptions for the properties in the JCB Fields editor. This covers the four ModalSelect descriptions in the bundled field type catalogue in `admin/sql/install.mysql.utf8.sql` and the corresponding upgrade text.

## Purpose and rationale

The descriptions in **Fields → Set Properties** come from the installed field type catalogue. They explain how to map an existing list filter, choose the source field's scope, require a prerequisite, and control visibility in the picker.

## Affected paths

| Change | Path | Stable location and purpose |
| --- | --- | --- |
| Created | `docs/graphical-user-interface-changes/2026-12-09-modal-select-property-descriptions.md` | Records verification and the catalogue reconciliation path. |
| Modified | `admin/sql/install.mysql.utf8.sql` | Updates the four property descriptions on ModalSelect field type GUID `a1cdb0a5-517c-425c-998a-333e92af3e32` for fresh installations. |
| Modified | `ComponentbuilderInstallerScript.php` | `updateModalSelectProperties()` refreshes exact matches for the previous bundled descriptions and adds missing properties with the new wording. |
| Modified | `libraries/vendor_jcb/tests/gui/specs/field.spec.js` | The ModalSelect property test checks the descriptions returned by the installed field editor. |

Moves and deletions have no entries.

## Impact

Authors see shorter help text in the existing read-only description fields. The text explains how the current row or form group supplies a value and which filter controls the picker can display. The same Fields editor reads the descriptions on a fresh install and after a package upgrade.

## Verification

| Check | Environment and result |
| --- | --- |
| `php -l ComponentbuilderInstallerScript.php` and `node --check libraries/vendor_jcb/tests/gui/specs/field.spec.js` | Passed with PHP 8.4.27 and Node 24.22.3. |
| Exercise `updateModalSelectProperties()` with the previous and current seed, a legacy JSON array, sparse keys, custom descriptions, and missing or malformed records | Passed with the Joomla 6.1.2 test runtime and a database boundary stub. The fresh seed and upgraded descriptions match. A second upgrade preserves the stored bytes, and a simulated concurrent edit takes precedence. |
| Compare the ModalSelect seed to its prior revision | All four strings are the same length or shorter. The remaining seed data matched. |

The updated `libraries/vendor_jcb/tests/gui/specs/field.spec.js` covers the descriptions rendered for ModalSelect. The installed-browser check runs in the pull request's GUI workflow. The local workspace has no Docker runtime for that workflow.

## Risks, limitations, and rollback

An import from an older catalogue revision can restore earlier descriptions. The postflight refreshes descriptions that exactly match the previously bundled text and preserves local wording. To roll back, revert the seed, upgrade method, and GUI assertion together. Installed field type wording can be reverted by restoring the prior descriptions for the four properties in the field type editor.

## Authoritative JCB source reconciliation

| Repository path | Authoritative source | Transfer required | Status | Next action |
| --- | --- | --- | --- | --- |
| `admin/sql/install.mysql.utf8.sql` | [JCB field type catalogue, ModalSelect record](https://github.com/joomengine/joomla-fieldtypes/blob/3be64d5/src/a1cdb0a5-517c-425c-998a-333e92af3e32/item.json) and the JCB component seed for that GUID | Yes | Source identified | Carry the four descriptions into the catalogue record and the seed when regenerating the component. |
| `ComponentbuilderInstallerScript.php` | JCB component definition's upgrade postflight and installer helper methods | Yes | Source identified | Carry the description refresh into the installer helper when regenerating the component. |
