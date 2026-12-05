# Frontend Modal Select on promoted edit forms

## Change identity and explicit permission

On 5 December 2026 the JCB maintainer authorized Codex to implement the revised frontend Modal Select proposal on `extension-builder/joomla`, branch `feature/frontend-modal-select`, including repeatable subforms. This authorizes changes to the Joomla 5 and 6 compiler templates under `admin/compiler/joomla_4` and `admin/compiler/joomla_6` for the site picker, promoted edit form and related field layout. Change record status is **Ready for review**.

## Purpose

A promoted edit form needs to select a record using the site's identity while preserving the administrator model's authored query and modal view behavior. The compiler discovers supported relationships from the completed form definition and emits the structures below only where needed. Compiled component PHP, field layouts and browser behavior all require template changes.

## Affected protected paths

### Created

- `admin/compiler/joomla_4/SITE_MODAL_SELECT_CONTROLLER.php`
- `admin/compiler/joomla_4/SITE_MODAL_SELECT_FOOT.php`
- `admin/compiler/joomla_4/SITE_MODAL_SELECT_FORM.php`
- `admin/compiler/joomla_4/SITE_MODAL_SELECT_HELPER.php`
- `admin/compiler/joomla_4/SITE_MODAL_SELECT_INPUT.php`
- `admin/compiler/joomla_4/SITE_MODAL_SELECT_LIST.php`
- `admin/compiler/joomla_4/SITE_MODAL_SELECT_MODEL.php`
- `admin/compiler/joomla_4/SITE_MODAL_SELECT_VIEW.php`
- `admin/compiler/joomla_4/SITE_PICKER_EDIT.php`
- `admin/compiler/joomla_4/SITE_PICKER_EDIT_TRAIT.php`
- `admin/compiler/joomla_4/SITE_PICKER_RETURN.php`
- `admin/compiler/joomla_4/site-modal-select.js`
- `admin/compiler/joomla_6/SITE_MODAL_SELECT_CONTROLLER.php`
- `admin/compiler/joomla_6/SITE_MODAL_SELECT_FOOT.php`
- `admin/compiler/joomla_6/SITE_MODAL_SELECT_FORM.php`
- `admin/compiler/joomla_6/SITE_MODAL_SELECT_HELPER.php`
- `admin/compiler/joomla_6/SITE_MODAL_SELECT_INPUT.php`
- `admin/compiler/joomla_6/SITE_MODAL_SELECT_LIST.php`
- `admin/compiler/joomla_6/SITE_MODAL_SELECT_MODEL.php`
- `admin/compiler/joomla_6/SITE_MODAL_SELECT_VIEW.php`
- `admin/compiler/joomla_6/SITE_PICKER_EDIT.php`
- `admin/compiler/joomla_6/SITE_PICKER_EDIT_TRAIT.php`
- `admin/compiler/joomla_6/SITE_PICKER_RETURN.php`
- `admin/compiler/joomla_6/site-modal-select.js`

### Modified

- `admin/compiler/joomla_4/ADMIN_VIEWS_HTML.php`
- `admin/compiler/joomla_4/ADMIN_VIEWS_MODEL.php`
- `admin/compiler/joomla_4/SITE_ADMIN_VIEW_CONTROLLER.php`
- `admin/compiler/joomla_4/SITE_ADMIN_VIEW_MODEL.php`
- `admin/compiler/joomla_4/SITE_DISPLAY_CONTROLLER.php`
- `admin/compiler/joomla_4/settings.json`
- `admin/compiler/joomla_6/ADMIN_VIEWS_HTML.php`
- `admin/compiler/joomla_6/ADMIN_VIEWS_MODEL.php`
- `admin/compiler/joomla_6/SITE_ADMIN_VIEW_CONTROLLER.php`
- `admin/compiler/joomla_6/SITE_ADMIN_VIEW_MODEL.php`
- `admin/compiler/joomla_6/SITE_DISPLAY_CONTROLLER.php`
- `admin/compiler/joomla_6/settings.json`

### Moved or renamed

None.

### Deleted

None.

## Implementation details

The Joomla 5 and Joomla 6 template families have corresponding responsibilities. Each row identifies an exact repository path and its implementation point.

| Repository path | Stable location | Change and purpose |
| --- | --- | --- |
| `admin/compiler/joomla_4/ADMIN_VIEWS_HTML.php` | HtmlView::display | Adds picker-only collection and preparation points so the original view hooks run with visible records. |
| `admin/compiler/joomla_4/ADMIN_VIEWS_MODEL.php` | list model constructor and SiteModalSelectModel trait insertion | Activates the existing list model in the site picker and isolates its state and lookups. |
| `admin/compiler/joomla_4/SITE_ADMIN_VIEW_CONTROLLER.php` | FormController class and postSaveHook | Exposes the normal create policy to the picker and records completed modal saves for promoted targets. |
| `admin/compiler/joomla_4/SITE_ADMIN_VIEW_MODEL.php` | getForm, save and canEditModalRecord | Adapts the site form after custom code, validates changed references and exposes the existing record policy. |
| `admin/compiler/joomla_4/SITE_DISPLAY_CONTROLLER.php` | DisplayController trait insertion | Installs the isolated site list task in components containing supported fields. |
| `admin/compiler/joomla_4/SITE_MODAL_SELECT_CONTROLLER.php` | SiteModalSelectController::jcbModalSelect | Checks the site session token and source and target permissions before loading the administrator list MVC. |
| `admin/compiler/joomla_4/SITE_MODAL_SELECT_FOOT.php` | private modal footer navigation | Emits previous and next navigation for the filtered set without revealing a count of hidden items. |
| `admin/compiler/joomla_4/SITE_MODAL_SELECT_FORM.php` | ModalSelectForm::prepare, prepareFilters, actions and validate | Adapts fields at their actual XML paths and checks changed relationships on save. |
| `admin/compiler/joomla_4/SITE_MODAL_SELECT_HELPER.php` | SiteModalSelectHelper::authorise, visible, find, canCreate and canEdit | Resolves compiled relationships and applies component, record, viewing level and effective form policy. |
| `admin/compiler/joomla_4/SITE_MODAL_SELECT_INPUT.php` | jcb.modal-select field layout | Resolves a permitted label and native Joomla dialog controls for the individual field instance. |
| `admin/compiler/joomla_4/SITE_MODAL_SELECT_LIST.php` | private modal layout and modalSelectRows | Runs existing modal body and footer hooks and returns the allowed row key and title to the opener. |
| `admin/compiler/joomla_4/SITE_MODAL_SELECT_MODEL.php` | SiteModalSelectModel::findSiteModalItem and getSiteModalPage | Uses the real query and post-processing hooks for selection, title resolution and visible pagination. |
| `admin/compiler/joomla_4/SITE_MODAL_SELECT_VIEW.php` | SiteModalSelectView::prepareSiteModalSelect and loadTemplate | Binds installed admin filters and fixes the picker template root independently of public site views. |
| `admin/compiler/joomla_4/SITE_PICKER_EDIT.php` | site target pickeredit form | Wraps the promoted edit body in a dialog-specific save and cancel form. |
| `admin/compiler/joomla_4/SITE_PICKER_EDIT_TRAIT.php` | SiteModalEditTrait::jcbModalEdit, jcbModalNew, jcbModalForm and jcbModalSubmit | Uses the site form controller and a session-bound dialog for opening, validation, save, cancel and return. |
| `admin/compiler/joomla_4/SITE_PICKER_RETURN.php` | site target pickerreturn layout | Lets the Joomla content-select asset return the committed result to its caller. |
| `admin/compiler/joomla_4/settings.json` | sitemodalselect and site_picker_edit structure entries | Maps conditional compiler structures to private component templates, helpers and assets. |
| `admin/compiler/joomla_4/site-modal-select.js` | joomla-dialog:open, message and subform-row-add listeners | Tracks the originating field instance and updates the Edit action from the returned row permissions. |
| `admin/compiler/joomla_6/ADMIN_VIEWS_HTML.php` | HtmlView::display | Adds picker-only collection and preparation points so the original view hooks run with visible records. |
| `admin/compiler/joomla_6/ADMIN_VIEWS_MODEL.php` | list model constructor and SiteModalSelectModel trait insertion | Activates the existing list model in the site picker and isolates its state and lookups. |
| `admin/compiler/joomla_6/SITE_ADMIN_VIEW_CONTROLLER.php` | FormController class and postSaveHook | Exposes the normal create policy to the picker and records completed modal saves for promoted targets. |
| `admin/compiler/joomla_6/SITE_ADMIN_VIEW_MODEL.php` | getForm, save and canEditModalRecord | Adapts the site form after custom code, validates changed references and exposes the existing record policy. |
| `admin/compiler/joomla_6/SITE_DISPLAY_CONTROLLER.php` | DisplayController trait insertion | Installs the isolated site list task in components containing supported fields. |
| `admin/compiler/joomla_6/SITE_MODAL_SELECT_CONTROLLER.php` | SiteModalSelectController::jcbModalSelect | Checks the site session token and source and target permissions before loading the administrator list MVC. |
| `admin/compiler/joomla_6/SITE_MODAL_SELECT_FOOT.php` | private modal footer navigation | Emits previous and next navigation for the filtered set without revealing a count of hidden items. |
| `admin/compiler/joomla_6/SITE_MODAL_SELECT_FORM.php` | ModalSelectForm::prepare, prepareFilters, actions and validate | Adapts fields at their actual XML paths and checks changed relationships on save. |
| `admin/compiler/joomla_6/SITE_MODAL_SELECT_HELPER.php` | SiteModalSelectHelper::authorise, visible, find, canCreate and canEdit | Resolves compiled relationships and applies component, record, viewing level and effective form policy. |
| `admin/compiler/joomla_6/SITE_MODAL_SELECT_INPUT.php` | jcb.modal-select field layout | Resolves a permitted label and native Joomla dialog controls for the individual field instance. |
| `admin/compiler/joomla_6/SITE_MODAL_SELECT_LIST.php` | private modal layout and modalSelectRows | Runs existing modal body and footer hooks and returns the allowed row key and title to the opener. |
| `admin/compiler/joomla_6/SITE_MODAL_SELECT_MODEL.php` | SiteModalSelectModel::findSiteModalItem and getSiteModalPage | Uses the real query and post-processing hooks for selection, title resolution and visible pagination. |
| `admin/compiler/joomla_6/SITE_MODAL_SELECT_VIEW.php` | SiteModalSelectView::prepareSiteModalSelect and loadTemplate | Binds installed admin filters and fixes the picker template root independently of public site views. |
| `admin/compiler/joomla_6/SITE_PICKER_EDIT.php` | site target pickeredit form | Wraps the promoted edit body in a dialog-specific save and cancel form. |
| `admin/compiler/joomla_6/SITE_PICKER_EDIT_TRAIT.php` | SiteModalEditTrait::jcbModalEdit, jcbModalNew, jcbModalForm and jcbModalSubmit | Uses the site form controller and a session-bound dialog for opening, validation, save, cancel and return. |
| `admin/compiler/joomla_6/SITE_PICKER_RETURN.php` | site target pickerreturn layout | Lets the Joomla content-select asset return the committed result to its caller. |
| `admin/compiler/joomla_6/settings.json` | sitemodalselect and site_picker_edit structure entries | Maps conditional compiler structures to private component templates, helpers and assets. |
| `admin/compiler/joomla_6/site-modal-select.js` | joomla-dialog:open, message and subform-row-add listeners | Tracks the originating field instance and updates the Edit action from the returned row permissions. |

## Impact

- Authorized site editors retain selection for administrator-only targets. New and Edit require an explicitly promoted target, an enabled field action and the target's own permissions. Edit follows the selected row.
- A supported field keeps Joomla's native labels, buttons, keyboard handling and dialog focus behavior. Scoped browser handling also applies to dynamically added repeatable rows.
- A component may keep a public list with the same name. Private picker templates and partials have their own root. Queries and custom display code run in the site application with the site identity.
- The change targets generated Joomla 5 and 6 components. The compiler recognizes internal native Modal Select fields with a resolvable local model and relationship key. Third-party selectors retain their own implementation.

## Verification

Verification in progress.

## Risks, limitations and rollback

Developer-provided model/view hooks run under the site application. Custom PHP that explicitly depends on administrator-only services, URLs or a backend session still requires the component author's attention. For rollback, revert the feature change, recompile the affected extension with the prior compiler and deploy the prior component package. The feature introduces no component database schema migration.

## Authoritative JCB source reconciliation

The repository checkout contains the distributable templates. The upstream JCB definition or maintained asset for each template still requires identification before the change can be marked reconciled. The component maintainer should trace each relative compiler path through JCB's own packaging definitions, apply the corresponding change there and compare a regenerated JCB package.

| Repository path | Authoritative source | Transfer required | Status | Owner and next action |
| --- | --- | --- | --- | --- |
| `admin/compiler/joomla_4/ADMIN_VIEWS_HTML.php` | JCB compiler template packaging definition, mapping unverified | Yes | Pending source identification | JCB maintainer to trace this asset and compare the regenerated file. |
| `admin/compiler/joomla_4/ADMIN_VIEWS_MODEL.php` | JCB compiler template packaging definition, mapping unverified | Yes | Pending source identification | JCB maintainer to trace this asset and compare the regenerated file. |
| `admin/compiler/joomla_4/SITE_ADMIN_VIEW_CONTROLLER.php` | JCB compiler template packaging definition, mapping unverified | Yes | Pending source identification | JCB maintainer to trace this asset and compare the regenerated file. |
| `admin/compiler/joomla_4/SITE_ADMIN_VIEW_MODEL.php` | JCB compiler template packaging definition, mapping unverified | Yes | Pending source identification | JCB maintainer to trace this asset and compare the regenerated file. |
| `admin/compiler/joomla_4/SITE_DISPLAY_CONTROLLER.php` | JCB compiler template packaging definition, mapping unverified | Yes | Pending source identification | JCB maintainer to trace this asset and compare the regenerated file. |
| `admin/compiler/joomla_4/SITE_MODAL_SELECT_CONTROLLER.php` | JCB compiler template packaging definition, mapping unverified | Yes | Pending source identification | JCB maintainer to trace this asset and compare the regenerated file. |
| `admin/compiler/joomla_4/SITE_MODAL_SELECT_FOOT.php` | JCB compiler template packaging definition, mapping unverified | Yes | Pending source identification | JCB maintainer to trace this asset and compare the regenerated file. |
| `admin/compiler/joomla_4/SITE_MODAL_SELECT_FORM.php` | JCB compiler template packaging definition, mapping unverified | Yes | Pending source identification | JCB maintainer to trace this asset and compare the regenerated file. |
| `admin/compiler/joomla_4/SITE_MODAL_SELECT_HELPER.php` | JCB compiler template packaging definition, mapping unverified | Yes | Pending source identification | JCB maintainer to trace this asset and compare the regenerated file. |
| `admin/compiler/joomla_4/SITE_MODAL_SELECT_INPUT.php` | JCB compiler template packaging definition, mapping unverified | Yes | Pending source identification | JCB maintainer to trace this asset and compare the regenerated file. |
| `admin/compiler/joomla_4/SITE_MODAL_SELECT_LIST.php` | JCB compiler template packaging definition, mapping unverified | Yes | Pending source identification | JCB maintainer to trace this asset and compare the regenerated file. |
| `admin/compiler/joomla_4/SITE_MODAL_SELECT_MODEL.php` | JCB compiler template packaging definition, mapping unverified | Yes | Pending source identification | JCB maintainer to trace this asset and compare the regenerated file. |
| `admin/compiler/joomla_4/SITE_MODAL_SELECT_VIEW.php` | JCB compiler template packaging definition, mapping unverified | Yes | Pending source identification | JCB maintainer to trace this asset and compare the regenerated file. |
| `admin/compiler/joomla_4/SITE_PICKER_EDIT.php` | JCB compiler template packaging definition, mapping unverified | Yes | Pending source identification | JCB maintainer to trace this asset and compare the regenerated file. |
| `admin/compiler/joomla_4/SITE_PICKER_EDIT_TRAIT.php` | JCB compiler template packaging definition, mapping unverified | Yes | Pending source identification | JCB maintainer to trace this asset and compare the regenerated file. |
| `admin/compiler/joomla_4/SITE_PICKER_RETURN.php` | JCB compiler template packaging definition, mapping unverified | Yes | Pending source identification | JCB maintainer to trace this asset and compare the regenerated file. |
| `admin/compiler/joomla_4/settings.json` | JCB compiler template packaging definition, mapping unverified | Yes | Pending source identification | JCB maintainer to trace this asset and compare the regenerated file. |
| `admin/compiler/joomla_4/site-modal-select.js` | JCB compiler template packaging definition, mapping unverified | Yes | Pending source identification | JCB maintainer to trace this asset and compare the regenerated file. |
| `admin/compiler/joomla_6/ADMIN_VIEWS_HTML.php` | JCB compiler template packaging definition, mapping unverified | Yes | Pending source identification | JCB maintainer to trace this asset and compare the regenerated file. |
| `admin/compiler/joomla_6/ADMIN_VIEWS_MODEL.php` | JCB compiler template packaging definition, mapping unverified | Yes | Pending source identification | JCB maintainer to trace this asset and compare the regenerated file. |
| `admin/compiler/joomla_6/SITE_ADMIN_VIEW_CONTROLLER.php` | JCB compiler template packaging definition, mapping unverified | Yes | Pending source identification | JCB maintainer to trace this asset and compare the regenerated file. |
| `admin/compiler/joomla_6/SITE_ADMIN_VIEW_MODEL.php` | JCB compiler template packaging definition, mapping unverified | Yes | Pending source identification | JCB maintainer to trace this asset and compare the regenerated file. |
| `admin/compiler/joomla_6/SITE_DISPLAY_CONTROLLER.php` | JCB compiler template packaging definition, mapping unverified | Yes | Pending source identification | JCB maintainer to trace this asset and compare the regenerated file. |
| `admin/compiler/joomla_6/SITE_MODAL_SELECT_CONTROLLER.php` | JCB compiler template packaging definition, mapping unverified | Yes | Pending source identification | JCB maintainer to trace this asset and compare the regenerated file. |
| `admin/compiler/joomla_6/SITE_MODAL_SELECT_FOOT.php` | JCB compiler template packaging definition, mapping unverified | Yes | Pending source identification | JCB maintainer to trace this asset and compare the regenerated file. |
| `admin/compiler/joomla_6/SITE_MODAL_SELECT_FORM.php` | JCB compiler template packaging definition, mapping unverified | Yes | Pending source identification | JCB maintainer to trace this asset and compare the regenerated file. |
| `admin/compiler/joomla_6/SITE_MODAL_SELECT_HELPER.php` | JCB compiler template packaging definition, mapping unverified | Yes | Pending source identification | JCB maintainer to trace this asset and compare the regenerated file. |
| `admin/compiler/joomla_6/SITE_MODAL_SELECT_INPUT.php` | JCB compiler template packaging definition, mapping unverified | Yes | Pending source identification | JCB maintainer to trace this asset and compare the regenerated file. |
| `admin/compiler/joomla_6/SITE_MODAL_SELECT_LIST.php` | JCB compiler template packaging definition, mapping unverified | Yes | Pending source identification | JCB maintainer to trace this asset and compare the regenerated file. |
| `admin/compiler/joomla_6/SITE_MODAL_SELECT_MODEL.php` | JCB compiler template packaging definition, mapping unverified | Yes | Pending source identification | JCB maintainer to trace this asset and compare the regenerated file. |
| `admin/compiler/joomla_6/SITE_MODAL_SELECT_VIEW.php` | JCB compiler template packaging definition, mapping unverified | Yes | Pending source identification | JCB maintainer to trace this asset and compare the regenerated file. |
| `admin/compiler/joomla_6/SITE_PICKER_EDIT.php` | JCB compiler template packaging definition, mapping unverified | Yes | Pending source identification | JCB maintainer to trace this asset and compare the regenerated file. |
| `admin/compiler/joomla_6/SITE_PICKER_EDIT_TRAIT.php` | JCB compiler template packaging definition, mapping unverified | Yes | Pending source identification | JCB maintainer to trace this asset and compare the regenerated file. |
| `admin/compiler/joomla_6/SITE_PICKER_RETURN.php` | JCB compiler template packaging definition, mapping unverified | Yes | Pending source identification | JCB maintainer to trace this asset and compare the regenerated file. |
| `admin/compiler/joomla_6/settings.json` | JCB compiler template packaging definition, mapping unverified | Yes | Pending source identification | JCB maintainer to trace this asset and compare the regenerated file. |
| `admin/compiler/joomla_6/site-modal-select.js` | JCB compiler template packaging definition, mapping unverified | Yes | Pending source identification | JCB maintainer to trace this asset and compare the regenerated file. |

## Final consistency check

All protected paths listed above were checked against the branch diff. Each has a stable implementation location and a pending reconciliation entry. The only protected subtree involved is `admin/compiler`.
