"""Installed Joomla contract for a City field that opens promoted State forms."""

import re
from urllib.parse import parse_qsl, urlencode, urlsplit, urlunsplit
from uuid import UUID, uuid4


def _query(url, **values):
    parts = urlsplit(url)
    query = dict(parse_qsl(parts.query, keep_blank_values=True))
    query.update(values)
    return urlunsplit(parts._replace(query=urlencode(query)))


def _token(page):
    name = page.options.get("csrf.token")
    if name:
        return {name: "1"}
    _, fields = page.form("adminForm")
    for name, value in fields.items():
        if re.fullmatch(r"[a-fA-F0-9]{32}", name) and str(value) == "1":
            return {name: "1"}
    raise AssertionError("The installed City form must supply its site CSRF token")


def _state_form(page):
    assert page.status == 200, f"State dialog returned HTTP {page.status} at {page.url}"
    action, fields = page.form("adminForm")
    assert fields.get("task") == "state.jcbModalSubmit", "State must submit to the scoped modal action"
    assert re.fullmatch(r"[a-f0-9]{32}", fields.get("pickerDialog", "")), "Missing dialog ticket"
    assert "jform[name]" in fields and "jform[country]" in fields, "The generated State form must render"
    return action, dict(fields)


def _returned(page):
    assert page.status == 200, f"State return failed at {page.url} (HTTP {page.status})"
    data = page.options.get("content-select-on-load")
    assert isinstance(data, dict), f"The modal must return Joomla's native result at {page.url}"
    return data


def verify_dialog(site, city_page, state_guid, country_guid):
    """Exercise validation, create, GUID edit and cancel through the installed site's actual URLs."""
    actions = city_page.actions("state")
    assert "create" in actions and "edit" in actions, "Promoted State must expose the authored modal actions"
    token = _token(city_page)

    # Open a known state by its GUID, with the same query Joomla sets on the Edit button.
    edit = site.get(_query(actions["edit"], guid=state_guid, titleKey="guid", **token))
    action, fields = _state_form(edit)
    assert fields.get("jform[guid]") == state_guid, "The target's edit() must receive the matching canonical ID"
    assert int(fields.get("jform[id]", 0)) > 0
    fields["pickerCancel"] = "1"
    returned = _returned(site.post(action, fields))
    assert returned == {"messageType": "joomla:cancel"}, "Cancel must keep the parent value intact"

    create = site.get(_query(actions["create"], **token))
    action, fields = _state_form(create)
    original_ticket = fields["pickerDialog"]
    fields.update({
        "jform[name]": "",
        "jform[country]": country_guid,
        "jform[iso2]": "XM",
        "jform[latitude]": "-22.5609",
        "jform[longitude]": "17.0658",
    })
    invalid = site.post(action, fields)
    action, fields = _state_form(invalid)
    assert fields["pickerDialog"] == original_ticket, "Validation must keep the same modal open"
    assert fields["jform[iso2]"] == "XM", "The failed validation must preserve the editor's data"

    name = "JCB modal state " + uuid4().hex[:12]
    fields.update({"jform[name]": name, "jform[country]": country_guid, "jform[iso2]": "XM"})
    saved = _returned(site.post(action, fields))
    assert saved.get("title") == name and saved.get("picker") == "city.state", saved
    assert str(UUID(str(saved.get("id")))) == saved["id"], "State returns the generated relation GUID"
    assert saved.get("canEdit") == "1", "The editor can reopen the new State"

    edit = site.get(_query(actions["edit"], guid=saved["id"], **token))
    action, fields = _state_form(edit)
    assert fields["jform[name]"] == name and fields["jform[guid]"] == saved["id"]
    fields["jform[name]"] = name + " revised"
    revised = _returned(site.post(action, fields))
    assert revised.get("id") == saved["id"] and revised.get("title") == fields["jform[name]"], revised

    # Joomla's native Edit button issues its check-in POST when the dialog closes via X/Escape.
    checkin = next(
        attrs["data-checkin-url"]
        for _, attrs in city_page.elements
        if attrs.get("data-button-action") == "edit" and "jcbModalDismiss" in attrs.get("data-checkin-url", "")
    )
    ticket = uuid4().hex
    abandoned = site.get(_query(actions["edit"], guid=state_guid, pickerDialog=ticket, **token))
    _, fields = _state_form(abandoned)
    assert fields["pickerDialog"] == ticket
    dismissed = site.post(_query(checkin, pickerDialog=ticket), {**token, "id": state_guid})
    assert dismissed.status == 200, "The native dialog dismissal must release its checkout"
    assert site.get(abandoned.url).status == 403, "A dismissed dialog cannot reopen a held edit"
    return saved["id"]
