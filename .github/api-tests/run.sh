#!/usr/bin/env bash
#
# Prove the JSON:API of a compiled JCB component through a real HTTP round trip.
#
# A Joomla is installed on a database this script is given, the released JCB
# package goes on it (that is where the console plugin with the compile command
# lives), and this working tree is installed over it the way JCB is installed:
# zipped, and handed to extension:install. The shipped demo component then
# gets the one thing it lacks for an API, a plugin of the webservices group
# carrying [[[API_ROUTES_METHOD]]], is compiled with this working tree's
# compiler, and is installed together with that plugin. Authored content-plugin
# handlers/forms from a pinned checkout are stored as a linked definition.
# The compiler generates its subscriber scaffolding, provider and installer;
# Joomla installs it and dispatches a real native form event. A user with an API
# token drives v1/demo/looks through PHP's built-in server:
# libraries/vendor_jcb/tests/api/scenarios.php says what is checked.
#
# No docker: the database is whatever JCB_DB_* names (a GitHub runner's own
# MySQL, a local MariaDB), and the site runs from a temporary directory.
#
# usage: .github/api-tests/run.sh [output-directory]
#
# Environment:
#   JCB_DB_HOST        Database host, with :port when not 3306 (default 127.0.0.1)
#   JCB_DB_USER        Database user that may create the database (default root)
#   JCB_DB_PASS        Its password (default root, as a GitHub runner's MySQL)
#   JCB_DB_NAME        Database to create and use (default jcb_api_tests)
#   JCB_JOOMLA         Joomla release to install (default 6.1.2)
#   JCB_PACKAGE_TAG    Tag of joomengine/pkg-component-builder to install first
#                      (default v6.1.6)
#   JCB_API_ACCESS_RUNTIME  Optional Joomla release for the focused API ACL suite
#   JCB_API_PORT       Port the built-in server listens on (default 8090)
#   JCB_API_HAMMER     Concurrent creates in the burst scenario (default 25)
#   JCB_API_REPRODUCE  Set to 1 to assert the create fails the way it did before
#                      the record-key fix, instead of running the scenarios
#   JCB_PLUGINS_SOURCE Checkout of extension-builder/plugins supplying the real
#                      FieldOrderingTabs source/forms (default .api-tests/plugin-source)
#   KEEP_SITE          Set to 1 to leave the site and server running afterwards
#
set -euo pipefail

REPO_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
OUT_DIR="${1:-${REPO_ROOT}/.api-tests}"
SUITE_DIR="${REPO_ROOT}/libraries/vendor_jcb/tests/api"
INFRA_DIR="${REPO_ROOT}/.github/test-infra"

JCB_DB_HOST="${JCB_DB_HOST:-127.0.0.1}"
JCB_DB_USER="${JCB_DB_USER:-root}"
JCB_DB_PASS="${JCB_DB_PASS:-root}"
JCB_DB_NAME="${JCB_DB_NAME:-jcb_api_tests}"
JCB_JOOMLA="${JCB_JOOMLA:-6.1.2}"
JCB_API_ACCESS_RUNTIME="${JCB_API_ACCESS_RUNTIME:-}"
JCB_PACKAGE_TAG="${JCB_PACKAGE_TAG:-v6.1.6}"
JCB_API_PORT="${JCB_API_PORT:-8090}"
JCB_API_HAMMER="${JCB_API_HAMMER:-25}"
JCB_API_REPRODUCE="${JCB_API_REPRODUCE:-0}"
KEEP_SITE="${KEEP_SITE:-0}"

DEMO_COMPONENT=1c20aec5-bf1a-44e7-9deb-d1c920ca591d
SITE="${OUT_DIR}/site"
BASE_URL="http://127.0.0.1:${JCB_API_PORT}"
API_USER=jcbapi
API_PASS='Jcb-Api-Tests-2026!'
SERVER_PID=""
PROOF_NAME=""

say() { printf '\n\033[1m==> %s\033[0m\n' "$*"; }

cleanup() {
	if [[ -n "${PROOF_NAME}" ]]
	then
		rm -f "${SITE}/${PROOF_NAME}"
	fi
	if [[ -n "${SERVER_PID}" && "${KEEP_SITE}" != "1" ]]
	then
		kill "${SERVER_PID}" >/dev/null 2>&1 || true
	fi
}
trap cleanup EXIT

# Every JCB and Joomla action goes through the site's console, the way a
# person would ask for it. Console commands run with live_site cleared, and
# the server runs with it set: PHP's built-in server reports its SAPI as
# cli-server, which Joomla's Uri::base() reads as a console run and answers
# every route with 404 unless live_site says where the site is.
console() {
	php -d memory_limit=1G "${SITE}/cli/joomla.php" "$@"
}

compile() {
	JCB_DISPOSABLE_TEST=1 JCB_API_SITE_ROOT="${SITE}" \
		php -d memory_limit=1G "${REPO_ROOT}/.github/api-tests/compile.php" \
		componentbuilder:compile:component "$@"
}

live_site() {
	sed -i "s#public \$live_site = '[^']*';#public \$live_site = '$1';#" "${SITE}/configuration.php"
}

prepare_package() {
	local package="$1" label="$2"
	# Joomla consumes ZIPs under its temporary directory during installation.
	# Capture the expected files while the archive still exists.
	python3 "${INFRA_DIR}/package-manifest.py" "${package}" > "${OUT_DIR}/${label}-installed.sha256"
}

verify_package() {
	local label="$1"
	(cd "${SITE}" && sha256sum --check "${OUT_DIR}/${label}-installed.sha256") > "${OUT_DIR}/${label}-verify.log" 2>&1 \
		|| { cat "${OUT_DIR}/${label}-verify.log"; return 1; }
}

start_server() {
	local label="$1" proof
	# An unrelated listener must never satisfy readiness or receive API tokens.
	python3 "${INFRA_DIR}/site-proof.py" port "${JCB_API_PORT}"
	if [[ -n "${PROOF_NAME}" ]]; then rm -f "${SITE}/${PROOF_NAME}"; fi
	proof="$(python3 "${INFRA_DIR}/site-proof.py" create "${SITE}")"
	read -r PROOF_NAME PROOF_VALUE <<< "${proof}"
	live_site "${BASE_URL}"
	php -S "127.0.0.1:${JCB_API_PORT}" -t "${SITE}" > "${OUT_DIR}/${label}.log" 2>&1 &
	SERVER_PID=$!
	python3 "${INFRA_DIR}/site-proof.py" verify "${BASE_URL}" "${PROOF_NAME}" "${PROOF_VALUE}" \
		--pid "${SERVER_PID}" --timeout 30 > "${OUT_DIR}/${label}-provenance.log" 2>&1 \
		|| { cat "${OUT_DIR}/${label}-provenance.log" "${OUT_DIR}/${label}.log"; return 1; }
}

mkdir -p "${OUT_DIR}"
OUT_DIR="$(cd "${OUT_DIR}" && pwd)"
SITE="${OUT_DIR}/site"
JCB_PLUGINS_SOURCE="${JCB_PLUGINS_SOURCE:-${OUT_DIR}/plugin-source}"
if [[ ! -s "${JCB_PLUGINS_SOURCE}/plg_content_componentbuilderfieldorderingtabs/src/Extension/ComponentbuilderFieldOrderingTabs.php" \
	|| ! -s "${JCB_PLUGINS_SOURCE}/plg_content_componentbuilderfieldorderingtabs/forms/admin_view.xml" ]]
then
	echo "Set JCB_PLUGINS_SOURCE to the pinned plugins checkout; the native plugin regression fixture is required."
	exit 1
fi
JCB_PLUGINS_SOURCE="$(cd "${JCB_PLUGINS_SOURCE}" && pwd)"

install_site() {
	local version="$1" database="$2" label="$3" archive="${OUT_DIR}/$3.zip"
	say "Joomla ${version} into ${SITE}"
	if [[ ! -s "${archive}" ]]
	then
		curl -fsSL -o "${archive}" \
			"https://github.com/joomla/joomla-cms/releases/download/${version}/Joomla_${version}-Stable-Full_Package.zip"
	fi
	rm -rf "${SITE}"
	mkdir -p "${SITE}"
	unzip -q "${archive}" -d "${SITE}"

	say "Installing Joomla on ${database} at ${JCB_DB_HOST}"
	(
		cd "${SITE}"
		php installation/joomla.php install \
			--site-name="JCB API tests" --admin-user="API Admin" --admin-username=apiadmin \
			--admin-password="${API_PASS}" --admin-email=apiadmin@jcb.invalid \
			--db-type=mysqli --db-host="${JCB_DB_HOST}" --db-user="${JCB_DB_USER}" --db-pass="${JCB_DB_PASS}" \
			--db-name="${database}" --db-prefix=jcb_ --db-encryption=0 --no-interaction
	) > "${OUT_DIR}/${label}-install.log" 2>&1
	tail -3 "${OUT_DIR}/${label}-install.log"
	realpath "${SITE}" > "${SITE}/.jcb-api-test-site"
	chmod 600 "${SITE}/.jcb-api-test-site"
}

install_site "$JCB_JOOMLA" "$JCB_DB_NAME" joomla

say "Installing the released JCB package ${JCB_PACKAGE_TAG}, for its console plugin"
rm -rf "${OUT_DIR}/pkg-src"
git clone -q --branch "${JCB_PACKAGE_TAG}" --depth 1 https://github.com/joomengine/pkg-component-builder.git "${OUT_DIR}/pkg-src"
(cd "${OUT_DIR}/pkg-src" && rm -f "${OUT_DIR}/pkg-jcb.zip" && zip -qr "${OUT_DIR}/pkg-jcb.zip" . -x '.git/*')
console extension:install --path "${OUT_DIR}/pkg-jcb.zip" --no-interaction > "${OUT_DIR}/package-install.log" 2>&1
grep -q "installed successfully" "${OUT_DIR}/package-install.log" || { cat "${OUT_DIR}/package-install.log"; exit 1; }

say "Installing this working tree the way JCB is installed"
PACKAGE="${OUT_DIR}/jcb-under-test.zip"
(
	cd "${REPO_ROOT}"
	rm -f "${PACKAGE}"
	zip -qr "${PACKAGE}" . -x '.git/*' '.github/*' '.api-tests/*' '.golden-master/*' '.gui-tests/*' 'libraries/vendor_jcb/tests/*'
)
prepare_package "${PACKAGE}" tree
console extension:install --path "${PACKAGE}" --no-interaction > "${OUT_DIR}/tree-install.log" 2>&1
grep -q "installed successfully" "${OUT_DIR}/tree-install.log" || { cat "${OUT_DIR}/tree-install.log"; exit 1; }
verify_package tree

say "Linking a webservices plugin to the demo component"
php "${SUITE_DIR}/seed-webservices-plugin.php" "${SITE}" "${DEMO_COMPONENT}"

target=6
if [[ -n "${JCB_API_ACCESS_RUNTIME}" ]]
then
	target="${JCB_API_ACCESS_RUNTIME%%.*}"
	JCB_DISPOSABLE_TEST=1 php "${SUITE_DIR}/seed-api-access.php" "${SITE}"
else
	say "Storing and linking the authored native content handler and forms"
	JCB_DISPOSABLE_TEST=1 php "${SUITE_DIR}/seed-native-content-plugin.php" \
		"${SITE}" "${JCB_PLUGINS_SOURCE}" "${DEMO_COMPONENT}" 2>&1 | tee "${OUT_DIR}/native-content-seed.log"

	say "Adding optional encoded fields to the disposable Demo source definition"
	JCB_DISPOSABLE_TEST=1 php "${SUITE_DIR}/seed-partial-patch.php" "${SITE}"

	say "Restricting the native site list to its dynamic-list HTTP fixture"
	JCB_DISPOSABLE_TEST=1 php "${SUITE_DIR}/seed-dynamic-list.php" "${SITE}"
fi

say "Compiling the demo component for Joomla ${target}"
rm -f "${SITE}"/tmp/*.zip
if ! compile --component="${DEMO_COMPONENT}" --joomla-version="${target}" \
	--add-build-date=2 --build-date=2026-01-01 --no-interaction > "${OUT_DIR}/compile.log" 2>&1
then
	cat "${OUT_DIR}/compile.log"
	exit 1
fi
ls -1 "${SITE}"/tmp/*.zip > /dev/null 2>&1 || { echo "The compile left no package."; cat "${OUT_DIR}/compile.log"; exit 1; }

# A power the compiler could not fetch leaves its placeholder in the output,
# and such a component fails at runtime in ways that have nothing to do with
# what is tested here, so say so before installing it.
unresolved=0
for package in "${SITE}"/tmp/*.zip
do
	while IFS= read -r file
	do
		if unzip -p "${package}" "${file}" | grep -q '___Power'
		then
			echo "Unresolved power placeholder in $(basename "${package}"): ${file}"
			unresolved=$((unresolved + 1))
		fi
	done < <(unzip -Z1 "${package}" | grep '\.php$' || true)
done
if [[ "${unresolved}" -gt 0 ]]
then
	echo "The compile could not resolve every power; read ${OUT_DIR}/compile.log."
	exit 1
fi

if [[ -n "${JCB_API_ACCESS_RUNTIME}" ]]
then
	# JCB is a Joomla 6 application; install its compiled output on the requested CMS.
	packages=("${SITE}"/tmp/com_demo_*.zip "${SITE}"/tmp/plg_webservices_demoapi_v*.zip)
	SITE="${OUT_DIR}/runtime"
	install_site "${JCB_API_ACCESS_RUNTIME}" "${JCB_DB_NAME}_runtime" "joomla-${JCB_API_ACCESS_RUNTIME}"
else
	packages=("${SITE}"/tmp/com_demo_*.zip "${SITE}"/tmp/plg_webservices_*.zip
		"${SITE}"/tmp/plg_content_componentbuilderfieldorderingtabs_*.zip)
fi

say "Installing the compiled demo and its linked test plugins"
for package in "${packages[@]}"
do
	[[ -s "${package}" ]] || { echo "Compile left a missing component or linked plugin package: ${package}"; cat "${OUT_DIR}/compile.log"; exit 1; }
	label="demo-$(basename "${package}" .zip)"
	prepare_package "${package}" "${label}"
	console extension:install --path "${package}" --no-interaction >> "${OUT_DIR}/demo-install.log" 2>&1
	verify_package "${label}"
	printf '    %s\n' "$(basename "${package}")"
done
php -r '
require $argv[1] . "/configuration.php";
$c = new JConfig();
[$host, $port] = str_contains($c->host, ":") ? explode(":", $c->host, 2) : [$c->host, 3306];
$db = new mysqli($host, $c->user, $c->password, $c->db, (int) $port);
$db->query("UPDATE `{$c->dbprefix}extensions` SET enabled = 1 WHERE folder = \"webservices\" AND element LIKE \"demo%\"");
echo "webservices plugin enabled\n";
' "${SITE}"

if [[ -z "${JCB_API_ACCESS_RUNTIME}" ]]
then
	say "Booting the installed native content provider and dispatching its real form event"
	JCB_DISPOSABLE_TEST=1 php "${SUITE_DIR}/verify-native-content-plugin.php" \
		"${SITE}" "${JCB_PLUGINS_SOURCE}" 2>&1 | tee "${OUT_DIR}/native-content-dispatch.log"
fi

say "A user with an API token"
console user:add --username="${API_USER}" --name="API Tests" --password="${API_PASS}" \
	--email="${API_USER}@jcb.invalid" --usergroup="Super Users" --no-interaction > "${OUT_DIR}/user.log" 2>&1
TOKEN="$(php "${SUITE_DIR}/token.php" "${SITE}" "${API_USER}")"

say "Native read-only and denied API users"
roleArgs=()
if [[ -n "${JCB_API_ACCESS_RUNTIME}" ]]; then roleArgs+=(--api-access); fi
JCB_DISPOSABLE_TEST=1 php "${SUITE_DIR}/seed-read-roles.php" "${SITE}" "${roleArgs[@]}"
console user:add --username=jcbapireader --name="API Readonly" --password="${API_PASS}" \
	--email=jcbapireader@jcb.invalid --usergroup="JCB API Readonly" --no-interaction > "${OUT_DIR}/reader-user.log" 2>&1
console user:add --username=jcbapidenied --name="API Denied" --password="${API_PASS}" \
	--email=jcbapidenied@jcb.invalid --usergroup="JCB API Denied" --no-interaction > "${OUT_DIR}/denied-user.log" 2>&1
READER_TOKEN="$(php "${SUITE_DIR}/token.php" "${SITE}" jcbapireader)"
DENIED_TOKEN="$(php "${SUITE_DIR}/token.php" "${SITE}" jcbapidenied)"

say "Serving the site on ${BASE_URL}"
start_server server

if [[ -n "${JCB_API_ACCESS_RUNTIME}" ]]
then
	console user:add --username=jcbapicomponentdenied --name="API Component Denied" --password="${API_PASS}" \
		--email=jcbapicomponentdenied@jcb.invalid --usergroup="JCB API Component Denied" --no-interaction > "${OUT_DIR}/component-denied-user.log" 2>&1
	COMPONENT_DENIED_TOKEN="$(php "${SUITE_DIR}/token.php" "${SITE}" jcbapicomponentdenied)"
	JCB_DISPOSABLE_TEST=1 python3 "${SUITE_DIR}/api-access.py" "${BASE_URL}" "${JCB_API_ACCESS_RUNTIME}" \
		"${TOKEN}" "${READER_TOKEN}" "${DENIED_TOKEN}" "${COMPONENT_DENIED_TOKEN}" | tee "${OUT_DIR}/api-access.log"
	for role in Reader Denied
	do
		user="jcbpicker${role,,}"
		console user:add --username="${user}" --name="Picker ${role}" --password="${API_PASS}" \
			--email="${user}@jcb.invalid" --usergroup="JCB Picker ${role}" --no-interaction > "${OUT_DIR}/${user}.log" 2>&1
	done
	JCB_DISPOSABLE_TEST=1 python3 "${SUITE_DIR}/site-modal-select.py" "${BASE_URL}" \
		"${API_USER}" jcbpickerreader jcbpickerdenied "${API_PASS}" | tee "${OUT_DIR}/site-modal-select.log"
	if [[ "${JCB_MODAL_BROWSER:-0}" == 1 ]]; then
		JCB_DISPOSABLE_TEST=1 node "${SUITE_DIR}/site-modal-select-browser.cjs" \
			"${BASE_URL}" "${API_USER}" "${API_PASS}" | tee "${OUT_DIR}/site-modal-select-browser.log"
	fi
	if [[ "${JCB_API_ACCESS_RUNTIME}" != 6.1.2 ]]
	then
		JCB_DISPOSABLE_TEST=1 php "${SUITE_DIR}/check-api-permissions-save.php" "${SITE}"
	fi
	exit 0
fi

if [[ "${JCB_API_REPRODUCE}" == "1" ]]
then
	say "Reproducing the create failure this tree is expected to carry"
	php "${SUITE_DIR}/scenarios.php" "${BASE_URL}" "${TOKEN}" v1/demo/looks --reproduce
else
	say "Driving v1/demo/looks"
	php "${SUITE_DIR}/scenarios.php" "${BASE_URL}" "${TOKEN}" v1/demo/looks --hammer="${JCB_API_HAMMER}"
	JCB_DISPOSABLE_TEST=1 php "${SUITE_DIR}/read-permissions.php" "${BASE_URL}" "${TOKEN}" "${READER_TOKEN}" "${DENIED_TOKEN}" v1/demo/looks
	JCB_DISPOSABLE_TEST=1 php "${SUITE_DIR}/partial-patch.php" "${SITE}" "${BASE_URL}" "${TOKEN}" v1/demo/looks
	JCB_DISPOSABLE_TEST=1 php "${SUITE_DIR}/dynamic-list.php" "${SITE}" "${BASE_URL}" "${TOKEN}" "${READER_TOKEN}"

	# Recompile source definitions with a plural word in the middle of the list
	# name. Item tasks must select Library_configModel, while list tasks select
	# Libraries_configModel; native inflection alone cannot distinguish them.
	# Restart the server so an old controller/namespace map cannot hide a defect.
	kill "${SERVER_PID}"
	wait "${SERVER_PID}" || true
	SERVER_PID=""
	live_site ''
	JCB_DISPOSABLE_TEST=1 php "${SUITE_DIR}/seed-model-role.php" "${SITE}" "${DEMO_COMPONENT}"
	rm -f "${SITE}"/tmp/*.zip
	say "Compiling Library Config / Libraries Config through the native compiler"
	compile --component="${DEMO_COMPONENT}" --joomla-version=6 \
		--add-build-date=2 --build-date=2026-01-01 --no-interaction > "${OUT_DIR}/model-role-compile.log" 2>&1

	for package in "${SITE}"/tmp/com_demo_*.zip "${SITE}"/tmp/plg_webservices_*.zip \
		"${SITE}"/tmp/plg_content_componentbuilderfieldorderingtabs_*.zip
	do
		[[ -s "${package}" ]] || { echo "Second compile left a missing package."; cat "${OUT_DIR}/model-role-compile.log"; exit 1; }
		while IFS= read -r file
		do
			if unzip -p "${package}" "${file}" | grep -q '___Power'
			then
				echo "Unresolved power placeholder in second compile: ${file}"
				exit 1
			fi
		done < <(unzip -Z1 "${package}" | grep '\.php$' || true)
		label="model-role-$(basename "${package}" .zip)"
		prepare_package "${package}" "${label}"
		console extension:install --path "${package}" --no-interaction >> "${OUT_DIR}/model-role-install.log" 2>&1
		verify_package "${label}"
	done

	JCB_DISPOSABLE_TEST=1 php "${SUITE_DIR}/verify-native-content-plugin.php" \
		"${SITE}" "${JCB_PLUGINS_SOURCE}" 2>&1 | tee "${OUT_DIR}/model-role-native-content-dispatch.log"

	for file in Library_configModel.php Libraries_configModel.php
	do
		[[ -s "${SITE}/administrator/components/com_demo/src/Model/${file}" ]] \
			|| { echo "Second compile is missing expected ${file}."; exit 1; }
	done
	grep -Fq "\$name = 'library_config';" "${SITE}/api/components/com_demo/src/Controller/Library_configController.php" \
		|| { echo "Item controller does not select the native singular model."; exit 1; }
	grep -Fq "\$name = 'libraries_config';" "${SITE}/api/components/com_demo/src/Controller/Libraries_configController.php" \
		|| { echo "List controller does not select the native plural model."; exit 1; }
	JCB_DISPOSABLE_TEST=1 php "${SUITE_DIR}/seed-read-roles.php" "${SITE}"
	start_server model-role-server
	say "Driving v1/demo/libraries_config with native model-role and read permissions"
	php "${SUITE_DIR}/scenarios.php" "${BASE_URL}" "${TOKEN}" v1/demo/libraries_config --hammer="${JCB_API_HAMMER}"
	JCB_DISPOSABLE_TEST=1 php "${SUITE_DIR}/read-permissions.php" "${BASE_URL}" "${TOKEN}" "${READER_TOKEN}" "${DENIED_TOKEN}" v1/demo/libraries_config
	JCB_DISPOSABLE_TEST=1 php "${SUITE_DIR}/partial-patch.php" "${SITE}" "${BASE_URL}" "${TOKEN}" v1/demo/libraries_config
fi
