# Offer contextual ModalSelect settings in the JCB field editor

## Change identity and permission

Codex implemented the field catalogue change on 2026-12-05 for branch `feature/modal-select-subform-filters`. It is ready for review. The JCB maintainer requested that component authors be able to set these XML properties on a native ModalSelect field and that the implementation ship in this repository. The protected changes cover the bundled field type in `admin/sql/install.mysql.utf8.sql` and the compiler templates for the requested list-model behavior. The Fields editor reads available property names, descriptions and examples from the installed catalogue.

## Affected paths

| Change | Repository path | Implementation |
| --- | --- | --- |
| Modified | `admin/sql/install.mysql.utf8.sql` | The `#__componentbuilder_fieldtype` seed for ModalSelect GUID `a1cdb0a5-517c-425c-998a-333e92af3e32` gains four optional, adjustable properties. |
| Modified | `ComponentbuilderInstallerScript.php` | Update postflight calls `updateModalSelectProperties()` after the schema and GUID checks. It adds missing properties by name, allocates available keys, preserves existing JSON array/object shape, and checks the original bytes before writing. This also upgrades existing installations when reinstalling the same version. |
| Modified | `libraries/vendor_jcb/tests/gui/specs/field.spec.js` | The “ModalSelect offers optional contextual picker settings in the field editor” test selects the actual field type through the administrator interface and checks its four editable values. |
| Modified | `admin/compiler/joomla_4/ADMIN_VIEWS_MODEL.php` | Insert optional compiler placeholders for class members, modal state preparation and completion, the list-query method name and the modal cache key. This template also serves the Joomla 5 target. |
| Modified | `admin/compiler/joomla_6/ADMIN_VIEWS_MODEL.php` | Apply the same hooks to the Joomla 6 list-model class, retaining the existing query, filter and ordering logic. |
| Created | `docs/graphical-user-interface-changes/2026-12-05-modal-select-field-properties.md` | Records this catalogue change and the external source reconciliation. |

There were no moves or deletions for this change.

## Impact

In **Fields → Set Properties**, authors of a new ModalSelect field see `unique_in_subform` set to `false`, empty `modal_filters` and `cascade_filters`, and `modal_filter_visibility` set to `show`. The descriptions explain the available scopes, mapping syntax, and visibility modes. The same native property rows and labels serve keyboard and screen-reader users. Saving the default values leaves ordinary picker behavior in effect. The compiler consumes the settings on opted-in fields.

Updates target only the bundled GUID. A customized property with the same name takes precedence. Other field types and existing field XML remain intact. An absent or unreadable field type is left as found. A concurrent edit takes precedence, and the next package update can supply any still-missing settings.

### Configuring related fields

| XML property | Default | Effect |
| --- | --- | --- |
| `unique_in_subform` | `false` | Use `true` to exclude selections in other rows of the nearest repeated collection. A standalone picker has no sibling rows. |
| `modal_filters` | Empty | Preset an existing list filter. Separate multiple `target=scope.field` mappings with commas. |
| `cascade_filters` | Empty | Require mapped source values before selection. Changing a prerequisite clears the dependent selection. |
| `modal_filter_visibility` | `show` | Use `hide_preset` for the preset controls, or `hide_all` for all modal filter controls. |

For example, a directory component has a root `country` field and a States list with a `country_id` filter. This standalone State field depends on the country selected on the edit form.

```xml
<field name="state" type="ModalSelect" label="State"
    select="true" clear="true"
    sql_title_table="#__directory_state" sql_title_column="title" sql_title_key="id"
    urlSelect="index.php?option=com_directory&amp;view=states&amp;layout=modal&amp;tmpl=component&amp;titleKey=id"
    cascade_filters="country_id=form.country"
    modal_filter_visibility="hide_preset" />
```

In the same component, each itinerary contains a `state` field and a nested list of stops. Each stop has a `district` and a City picker. Place this field in the stop subform. Cities are constrained by the stop’s district and its enclosing itinerary’s state. Selected cities are excluded only from the other stops of that itinerary. The Cities list must already implement the `district_id` and `state_id` filters.

```xml
<field name="city" type="ModalSelect" label="City"
    select="true" clear="true"
    sql_title_table="#__directory_city" sql_title_column="title" sql_title_key="id"
    urlSelect="index.php?option=com_directory&amp;view=cities&amp;layout=modal&amp;tmpl=component&amp;titleKey=id"
    cascade_filters="state_id=parent.state"
    modal_filters="district_id=row.district"
    unique_in_subform="true" modal_filter_visibility="hide_preset" />
```

The compiler fills the optional list-model hooks after processing fields in all views so that a picker can reference a list compiled earlier. Existing models without an enhanced picker receive empty hook values.

The shared JavaScript reads the current form when Select opens. Short requests travel in the native picker URL. For long exclusion lists it first posts the context to the same component with Joomla’s CSRF token, then opens the list using a session handle. Each session keeps up to eight such openings per component for 15 minutes. Reopening the picker reads the form again.

The generated administrator and site edit views load the same asset. A site selector uses the route supplied by its field. Providing a site route to the generated list is part of the separate frontend ModalSelect work.

## Verification

| Check | Environment and result |
| --- | --- |
| `php -l ComponentbuilderInstallerScript.php` and `node --check libraries/vendor_jcb/tests/gui/specs/field.spec.js` | Passed with PHP 8.4.28 and Node 24.22.3. |
| Execute the postflight migration against the original 27-property seed, then compare decoded properties to the new SQL seed evaluated by MariaDB | Passed with Joomla 6.2.1 and MariaDB 11.8.9. Each existing row retained its contents, four rows were added, and a second run preserved the exact stored bytes. |
| Repeat with sparse and occupied custom keys, an existing same-name definition, a legacy JSON array, and malformed JSON | Passed with the same Joomla database driver. Existing keys, definitions and array order survived, and malformed input was untouched. |
| Playwright `field.spec.js --grep 'ModalSelect offers'` against a disposable installed site after the upgrade | Passed in Chromium 158 with Joomla 6.2.1. The authenticated setup and new Fields regression both passed. |

This focused authoring check ran in Chromium. Other browser engines and Joomla host versions were outside this check.

## Authoritative JCB source reconciliation

| Repository path | Authoritative source | Transfer required | Status | Owner and next action |
| --- | --- | --- | --- | --- |
| `admin/sql/install.mysql.utf8.sql` | [JCB field type catalogue, ModalSelect record](https://github.com/joomengine/joomla-fieldtypes/blob/3be64d5/src/a1cdb0a5-517c-425c-998a-333e92af3e32/item.json) and the JCB component seed for the same GUID | Yes | Source identified | JCB maintainers should add the four named entries to the upstream record and include them when regenerating the component seed. |
| `admin/compiler/joomla_4/ADMIN_VIEWS_MODEL.php` | Joomla 4/5 admin list-model generator template, consumed by the compiler’s model finalization | Yes | Source identified | JCB maintainers should carry the five modal placeholders into the maintained template when packaging the compiler. |
| `admin/compiler/joomla_6/ADMIN_VIEWS_MODEL.php` | Joomla 6 admin list-model generator template, consumed by the same model finalization | Yes | Source identified | JCB maintainers should carry the same placeholders into the maintained Joomla 6 template. |
| `ComponentbuilderInstallerScript.php` | JCB component definition’s update postflight and installer helper methods | Yes | Source identified | JCB maintainers should retain the missing-property merge when regenerating the package installer. |

Until the field type catalogue is reconciled, explicitly reimporting an older upstream record can remove the optional rows from the editor. Reinstalling the updated JCB package merges them again. Reverting the seed and installer removes the feature from future installations. On existing databases, the four property definitions may safely remain, or the maintainer can remove the entries after checking for local customizations.
