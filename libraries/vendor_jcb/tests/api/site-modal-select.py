"""Exercise generated modal relationships using a site login and Joomla's own forms."""

import http.cookiejar
import json
import os
import re
import sys
import urllib.error
import urllib.request
from html.parser import HTMLParser
from urllib.parse import parse_qsl, urlencode, urljoin, urlsplit, urlunsplit

from site_modal_dialog import verify_dialog


def query(url, **values):
    parts = urlsplit(url)
    params = dict(parse_qsl(parts.query, keep_blank_values=True))
    params.update(values)
    return urlunsplit(parts._replace(query=urlencode(params)))


class Page(HTMLParser):
    void = set("area base br col embed hr img input link meta param source track wbr".split())

    def __init__(self, response):
        super().__init__()
        self.status = response.status
        self.url = response.geturl()
        self.html = response.read().decode("utf-8")
        self.options = {}
        self.error = []
        self.elements = []
        self.stack = []
        self.groups = []
        self.forms = {}
        self.feed(self.html)

    def handle_starttag(self, tag, attrs):
        attrs = dict(attrs)
        self.elements.append((tag, attrs))
        inherited = self.stack[-1][1].copy() if self.stack else {}
        if tag == "blockquote" and self.status >= 400:
            inherited["error"] = True
        classes = attrs.get("class", "").split()
        if tag == "form":
            form = (urljoin(self.url, attrs.get("action", "")), {})
            inherited["form"] = form
            self.forms[attrs.get("id", attrs.get("name", ""))] = form
        elif tag == "template":
            inherited["inert"] = True
        if "jcb-site-modal-select" in classes or (
            "js-modal-content-select-field" in classes and "group" not in inherited
        ):
            inherited["group"] = {"actions": {}, "name": ""}
            self.groups.append(inherited["group"])
        if tag == "button" and attrs.get("data-modal-config") and "group" in inherited:
            config = json.loads(attrs["data-modal-config"])
            inherited["group"]["actions"][attrs["data-button-action"]] = urljoin(self.url, config["src"])
        if "group" in inherited and tag == "input" and "js-input-value" in classes:
            inherited["group"]["name"] = attrs["name"]
        if tag == "script" and "joomla-script-options" in classes:
            inherited["options"] = True
        name = attrs.get("name")
        if "form" in inherited and not inherited.get("inert") and "disabled" not in attrs:
            fields = inherited["form"][1]
            if tag == "input" and name:
                kind = attrs.get("type", "text")
                if kind not in ("button", "submit", "image", "file") and (
                    kind not in ("checkbox", "radio") or "checked" in attrs
                ):
                    fields[name] = attrs.get("value", "on" if kind in ("checkbox", "radio") else "")
            elif tag == "select" and name:
                inherited["select"] = name
                inherited["multiple"] = "multiple" in attrs
            elif tag == "option" and "select" in inherited:
                key = inherited["select"]
                if inherited["multiple"] and "selected" in attrs:
                    fields.setdefault(key, []).append(attrs.get("value", ""))
                elif not inherited["multiple"] and (key not in fields or "selected" in attrs):
                    fields[key] = attrs.get("value", "")
            elif tag == "textarea" and name:
                inherited["textarea"] = name
                fields[name] = ""
        if tag not in self.void:
            self.stack.append((tag, inherited))

    def handle_endtag(self, tag):
        for index in range(len(self.stack) - 1, -1, -1):
            if self.stack[index][0] == tag:
                del self.stack[index:]
                return

    def handle_data(self, data):
        if self.stack:
            node = self.stack[-1][1]
            if node.get("error") and data.strip():
                self.error.append(data.strip())
            if node.get("options"):
                self.options.update(json.loads(data))
            elif "textarea" in node:
                node["form"][1][node["textarea"]] += data

    def actions(self, name):
        return next(group["actions"] for group in self.groups if group["name"] == f"jform[{name}]")

    def form(self, name):
        action, fields = self.forms[name]
        return action, fields.copy()


class Site:
    def __init__(self, base):
        self.base = base
        self.opener = urllib.request.build_opener(
            urllib.request.ProxyHandler({}), urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar())
        )

    def request(self, url, body=None):
        url = urljoin(self.base, url)
        if urlsplit(url).netloc != urlsplit(self.base).netloc:
            raise ValueError("The fixture only uses the local Joomla site")
        try:
            response = self.opener.open(url, data=body, timeout=30)
        except urllib.error.HTTPError as error:
            response = error
        with response:
            return Page(response)

    def get(self, url):
        return self.request(url)

    def post(self, url, fields):
        return self.request(url, urlencode(fields, doseq=True).encode())

    def login(self, username, password):
        url = "/index.php?option=com_users&view=login"
        page = self.get(url)
        action, fields = next((action, fields.copy()) for action, fields in page.forms.values()
                              if "username" in fields and "password" in fields)
        fields.update(username=username, password=password)
        logged_in = self.post(action, fields)
        assert logged_in.status == 200 and any(
            fields.get("task") == "user.logout" for _, fields in logged_in.forms.values()
        ), "Site login failed"


def rows(page):
    assert page.status == 200, f"Picker returned HTTP {page.status}: {' '.join(page.error) or urlsplit(page.url).path}"
    result = page.options.get("com_demo.modalSelectRows")
    assert isinstance(result, dict), f"Picker row data missing at {page.url}"
    assert {attrs.get("data-id") for _, attrs in page.elements if "data-content-select" in attrs} == set(result)
    return result


def run(base, admin, reader, denied, password):
    if os.getenv("JCB_DISPOSABLE_TEST") != "1" or not re.fullmatch(r"http://127\.0\.0\.1:\d+", base):
        raise ValueError("Modal tests require the disposable loopback site")
    site = Site(base)
    site.login(admin, password)
    state = site.get("/index.php?option=com_demo&task=state.add")
    assert state.status == 200, f"Opening the State form returned HTTP {state.status}"
    country_actions = state.actions("country")
    assert set(country_actions) == {"select"}, country_actions
    token = state.options["csrf.token"]
    picker = query(country_actions["select"], **{token: 1})
    countries = site.get(picker)
    countries_by_title = {row["title"]: guid for guid, row in rows(countries).items()}
    country_guid = countries_by_title["Namibia"]
    assert all(row["canEdit"] == "0" for row in rows(countries).values())
    assert 'id="public-countries-fixture"' not in countries.html

    action, fields = countries.form("adminForm")
    fields["filter[search]"] = "Namibia"
    filtered = site.post(action, fields)
    assert set(rows(filtered)) == {country_guid}, "The picker must use native list search"
    public = site.get("/index.php?option=com_demo&view=countries")
    assert public.status == 200 and 'id="public-countries-fixture"' in public.html

    city = site.get("/index.php?option=com_demo&task=city.add")
    state_actions = city.actions("state")
    assert set(state_actions) == {"select", "create", "edit"}, state_actions
    state_list = site.get(query(state_actions["select"], **{token: 1}))
    states = rows(state_list)
    state_guid = next(guid for guid, row in states.items() if row["title"] == "Khomas")
    assert states[state_guid]["canEdit"] == "1"

    filter_field = next(group for group in state_list.groups if group["name"] == "filter[country]")
    assert set(filter_field["actions"]) == {"select"}
    filter_list = site.get(query(filter_field["actions"]["select"], **{token: 1}))
    assert country_guid in rows(filter_list)
    action, filters = state_list.form("adminForm")
    filters["list[limit]"] = "5"
    first = site.post(action, filters)
    first_rows = rows(first)
    next_url = next(attrs["href"] for tag, attrs in first.elements if tag == "a" and attrs.get("rel") == "next")
    second_rows = rows(site.get(urljoin(first.url, next_url)))
    assert len(first_rows) == 5 and second_rows and not first_rows.keys() & second_rows.keys()
    verify_dialog(site, city, state_guid, country_guid)

    look = site.get("/index.php?option=com_demo&task=look.add")
    repeated = [group for group in look.groups if "[addresses]" in group["name"]
                and group["name"].endswith("[country]")]
    assert repeated, "A new Addresses subform row must include the site Country picker"
    for group in repeated:
        assert set(group["actions"]) == {"select"}
        nested = site.get(query(group["actions"]["select"], **{token: 1}))
        assert country_guid in rows(nested)

    selector = Site(base)
    selector.login(reader, password)
    reader_state = selector.get("/index.php?option=com_demo&task=state.add")
    reader_actions = reader_state.actions("country")
    assert set(reader_actions) == {"select"}
    visible = selector.get(query(reader_actions["select"], **{reader_state.options["csrf.token"]: 1}))
    assert set(rows(visible)) == {country_guid}, "Only the Country in a visible access level may be selected"

    restricted = Site(base)
    restricted.login(denied, password)
    restricted_state = restricted.get("/index.php?option=com_demo&task=state.add")
    assert restricted_state.actions("country") == {}, "Country list ACL must hide Select"
    denied_page = restricted.get(query(country_actions["select"], **{restricted_state.options["csrf.token"]: 1}))
    assert denied_page.status == 403 and "com_demo.modalSelectRows" not in denied_page.options
    print("Public view, site ACL, native filtering, repeated rows, edit validation, save and cancel passed.")


if __name__ == "__main__":
    run(*sys.argv[1:])
