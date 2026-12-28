#!/usr/bin/env python3
"""
WordPress Credits Dashboard Builder

Fetches data from Airtable and builds the dashboard JSON data blob.
"""
import os
import json
import re
import sys
import time
import requests
from datetime import datetime, date, timezone
from pathlib import Path

# Configuration
BASE_ID = "appIzQKfwTn5dyPVp"
API_URL = "https://api.airtable.com/v0"

# Table IDs
TABLES = {
    "students_reports": "tbljYkkVGbeoaWEtY",
    "students": "tbla8GZg5x6NY7aWt",
    "mentors": "tblJmEYgBWYxVuzUw",
    "institutions": "tbl4V0FEbzRP7I2w2",
    "sponsors": "tbluji8wknOZr55fa",
    "languages": "tblaxEPaabmlccHWn",
    "contribution_areas": "tblUBEXiS3QKUCXHf",
    "countries": "tbltB7GSRoTtSi4Ps",
    "lessons": "tblGYMK0VpwMv3Bsy",
    "feedback": "tblx3TH6fp4edQJDm",
}

# Field IDs
FIELDS = {
    "students_reports": {
        "name": "fldyXVlkChJaO9Q47",
        "email": "fldGfPd4fF9lxAXYI",
        "status": "fldCMdqqJGAUQ9nbV",
        "institution": "fldRqJlE4nwZQR3QO",
        "hours": "fld7msftOzCxAG5E3",
        "wp_profile": "fld2rGCjmvTZg5DLg",
        "teams": "fldwPGiajTLTu1Vqi",
        "internship_end_date": "fldLwLXupWurmimc7",
        "internship_start_date": "fldeadC0FAkXAxa17",
        "first_contribution": "fld9AmBSoV87iaeMU",  # "Post Reflection: Your First Contribution"
        "event_url": "fldJODnqx8jxGn0ra",            # WP event participation URL
        "website_url": "fld2n1L2vcwDtlPlg",          # Personal Website URL (site built)
        "lessons": "fldE1rkXbTWJe8bBq",
        "mentor": "fldSBTwMgno8ecQ2X",
        # Learn course grade fields (non-empty = completed)
        "grade_open_source": "fld8OJCdWSIvt31ay",
        "grade_decisions": "fldo4NPCj2kyRvgiZ",
        "grade_etiquette": "fldER6s99C6hxxwg9",
        "grade_voice": "fld8Utsr9D5roQYo0",
        "grade_conflict": "fldwKJ8RlnXB0nytX",
        "grade_beginner_user": "fldTNFxjYdNligmj5",
        "grade_intermediate_user": "fldqcMjyR2jtdmxyZ",
        "grade_advanced_user": "fldKK2MJbLClz6MUv",
        "grade_beginner_dev": "fldGJ9A04aH2UWxTt",
        "grade_intermediate_theme": "fldy56jmos6xu9FvR",
        "grade_beginner_designer": "fldsxMTOWSK0QUlVS",
    },
    "students": {
        "full_name": "fldvGRKcyRBACeX9t",
        "email": "fldIj9twnzJ0oISpy",
        "start_date": "fldoM2MDWAJAs2seh",
        "field_of_study": "fldwVUA9HZUhZFxJL",
        "internship_end_date": "fld6DQEFvDcaM9PuZ",
        "wp_profile": "fldqZWsRYplXlc8E4",
    },
    "mentors": {
        "full_name": "fldHYNbsylHn4SPQI",
        "wp_profile": "fld8RNVcZ861zDRp5",
        "status": "fldxe86OLwnyWqRSD",
        "country": "fldEdaWeBP8er8XwM",
        "languages": "fldXfYWBQgoo8LNpQ",
        "students": "fld7b9hj4UG14KohI",
        "student_reports": "fldnbYOM2vHPwJjpg",
        "sponsored": "fldFypFl2gQkUszXn",
        "sponsor_company": "fldtdhRzXWpfcb13w",
    },
    "institutions": {
        "name": "fldZQBu7XS2Z29jx4",
        "city": "fldinUAUulxqjZ7d5",
        "country": "fldMZYV5XmC6FbewY",
        "current_stage": "fld4l5x6ScLSLaJZl",
        "website": "fldbpCAGd36ejjkaE",
        "confirmed_on": "fldBANuJmJOBRQFs8",
    },
    "sponsors": {
        "company_name": "fldezMq2OBVeqn0DK",
        "status": "fld4woELctFTrNzNa",
    },
    "languages": {
        "name": "flducizfXx3Lz4cid",
    },
    "contribution_areas": {
        "name": "flduk4myvdidZsAlH",
    },
    "countries": {
        "name": "fldtNqCEbpwdo9F2t",
    },
    # Lessons table holds the raw feedback-form submissions. Form 3 (the end-of-
    # program form) is identified by any of these fields being populated; the
    # record's createdTime is the Form 3 submission date.
    "lessons": {
        "f3_impact": "fld5idMQUwwpiljWf",
        "f3_recommend": "fldKXSzK5zkGRe8OC",
        "f3_keep": "fld4yTcZWUxdYiiiz",
    },
    # Student feedback (student-linked layer). Aggregate, experience-only.
    "feedback": {
        "ease": "fldn7M6U4xXurEgJ2",          # rating 1-5
        "satisfaction": "fldJPTEix369b8NOw",   # rating 1-5
        "impact": "fldxtEUsunNgjyKXV",         # rating 1-5
        "confidence": "fldgnTd61qnS22D81",     # select (asked at the mid-program form)
        "recommend": "fldZXbvOTIGad6r90",      # select: likely / neither / unlikely
        "keep": "fld8RZMdCLYKtwcLN",           # select: likely / neither / unlikely
    },
}

# City coordinates for the partner map. The map markers are generated at build
# time from the same CONFIRMED set the counts read (see build_inst_markers), so
# neither can show a partner the other has never heard of. This table only
# supplies a location.
#
# They are not, however, the same tally. The counts are per UNIVERSITY (see
# SAME_UNIVERSITY) while the map is per LOCATION, so a university running the
# program in two places draws two pins and counts once. That is intended: the
# map answers where our partners are, not how many there are.
#
# Keyed by (lowercased city, resolved country) so Airtable's inconsistent casing
# ("KOLHAPUR", "madrid", "TOLEDO") all resolve. Value is (lat, lng, display_city);
# the display name lives here so the popup shows "Kraków", not Airtable's "Krakow".
#
# When a NEW city is confirmed and has no entry here, that institution is absent
# from the MAP only (the build logs a warning) — it still counts in every number.
# Add the city's coordinates here to place its pin.
CITY_COORDS = {
    ("dhaka", "Bangladesh"): (23.7644, 90.389, "Dhaka"),
    ("kishoreganj", "Bangladesh"): (24.4449, 90.7766, "Kishoreganj"),
    ("bogura", "Bangladesh"): (24.8481, 89.3728, "Bogura"),
    ("pisa", "Italy"): (43.4715, 10.6798, "Pisa"),
    ("bologna", "Italy"): (44.4938, 11.3426, "Bologna"),
    ("trento", "Italy"): (46.0664, 11.1258, "Trento"),
    # Airtable stores the city in Italian; the popup shows the English name.
    ("roma", "Italy"): (41.8933, 12.4829, "Rome"),
    ("ferrara", "Italy"): (44.8373, 11.6186, "Ferrara"),
    ("bari", "Italy"): (41.1258, 16.862, "Bari"),
    ("san josé", "Costa Rica"): (9.9328, -84.0796, "San José"),
    ("cartago", "Costa Rica"): (9.8157, -83.6944, "Cartago"),
    ("managua", "Nicaragua"): (12.1547, -86.2737, "Managua"),
    ("albuquerque", "United States"): (35.0841, -106.651, "Albuquerque"),
    ("madison", "United States"): (40.7598, -74.4171, "Madison"),
    ("new york city", "United States"): (40.7128, -74.006, "New York City"),
    ("brooklyn", "United States"): (40.6526, -73.9497, "Brooklyn"),
    ("riga", "Latvia"): (56.9494, 24.1052, "Riga"),
    ("santa cruz", "Bolivia"): (-17.7834, -63.1821, "Santa Cruz de la Sierra"),
    ("krakow", "Poland"): (50.0619, 19.9369, "Kraków"),
    ("białystok", "Poland"): (53.1325, 23.1688, "Białystok"),
    ("toledo", "Spain"): (39.8559, -4.0243, "Toledo"),
    ("madrid", "Spain"): (40.4168, -3.7035, "Madrid"),
    ("zaragoza", "Spain"): (41.6916, -0.9101, "Zaragoza"),
    ("huesca", "Spain"): (42.1361, -0.0298, "Huesca"),
    ("estepona", "Spain"): (36.4268, -5.1468, "Estepona"),
    ("salamanca", "Spain"): (40.9652, -5.664, "Salamanca"),
    ("a coruña", "Spain"): (43.3466, -8.4127, "A Coruña"),
    ("granada", "Spain"): (37.1773, -3.5986, "Granada"),
    ("l'hospitalet de llobregat", "Spain"): (41.3596, 2.0999, "L'Hospitalet de Llobregat"),
    ("valencia", "Spain"): (39.4697, -0.3763, "Valencia"),
    ("kolhapur", "India"): (16.7028, 74.2405, "Kolhapur"),
    ("kolkata", "India"): (22.5726, 88.3639, "Kolkata"),
    ("pula", "Croatia"): (44.8702, 13.8455, "Pula"),
    ("kampala", "Uganda"): (0.3177, 32.5814, "Kampala"),
    ("helsinki", "Finland"): (60.1666, 24.9435, "Helsinki"),
    ("kathmandu", "Nepal"): (27.7172, 85.324, "Kathmandu"),
    ("tangerang selatan", "Indonesia"): (-6.2885, 106.7181, "Tangerang Selatan"),
    ("serang", "Indonesia"): (-6.117, 106.1518, "Serang"),
    ("purwokerto", "Indonesia"): (-7.4279, 109.2409, "Purwokerto"),
    ("athens", "Greece"): (37.9838, 23.7275, "Athens"),
    ("bucharest", "Romania"): (44.4268, 26.1025, "Bucharest"),
    ("cochabamba", "Bolivia"): (-17.4012, -66.1676, "Cochabamba"),
    ("udupi", "India"): (13.3409, 74.7421, "Udupi"),
    ("kundapura", "India"): (13.6255, 74.691, "Kundapura"),
    # Airtable stores this one as "Cagayan de Oro City"; the key must match the
    # stored city exactly (lowercased), while the display name drops the
    # redundant "City" the way other entries tidy casing and diacritics.
    ("cagayan de oro city", "Philippines"): (8.4756, 124.6422, "Cagayan de Oro"),
}

# Institutions that Airtable holds as a single record but that operate more than
# one physical campus. Listed here so the map draws a pin per campus with its own
# label; the partner-institution COUNT and per-country breakdown are unaffected —
# it is one university, counted once, shown in two places. Keyed by the Airtable
# name; each campus is (lowercased city, country, display label). The city must
# have an entry in CITY_COORDS above.
CAMPUS_OVERRIDES = {
    "Universidad Privada Franz Tamayo (UNIFRANZ)": [
        ("santa cruz", "Bolivia", "Universidad Privada Franz Tamayo Santa Cruz de la Sierra"),
        ("cochabamba", "Bolivia", "Universidad Privada Franz Tamayo Cochabamba"),
    ],
}


def clean_website(url):
    """Normalise an institution website field into a usable https link, or None.

    Adds a scheme when the field is a bare domain, and rejects search-engine
    redirect junk (some records hold a Bing/Google "click" URL instead of the
    real site) so those show as plain text rather than a broken-looking link.
    """
    if not url:
        return None
    url = url.strip()
    if not url:
        return None
    low = url.lower()
    if "bing.com/ck" in low or "google.com/url" in low or "/ck/a" in low:
        return None
    if not low.startswith(("http://", "https://")):
        url = "https://" + url
    return url


def build_inst_markers(institutions_records, countries_lookup):
    """Generate partner-map markers from the confirmed institutions.

    Groups confirmed institutions by (city, country) into one pin each, whose
    popup lists every institution in that city. A confirmed institution with no
    coordinates in CITY_COORDS is skipped from the map (logged) but is unaffected
    everywhere else, so the map is always a subset-or-equal view of the same
    confirmed set the counts are built from.
    """
    by_city = {}
    missing = set()

    def place(display_city, country, lat, lng, inst_name, url):
        entry = by_city.setdefault((display_city, country),
                                   {"city": display_city, "country": country, "lat": lat, "lng": lng, "institutions": []})
        entry["institutions"].append({"name": inst_name, "url": url})

    for rec in institutions_records:
        stage = select_name(get_field_value(rec, FIELDS["institutions"]["current_stage"]))
        if status_key(stage) != "confirmed":
            continue
        name = (get_field_value(rec, FIELDS["institutions"]["name"]) or "").strip()
        country_ids = get_field_value(rec, FIELDS["institutions"]["country"]) or []
        country = countries_lookup[country_ids[0]]["name"] if country_ids and country_ids[0] in countries_lookup else None
        if not name or not country:
            continue
        url = clean_website(get_field_value(rec, FIELDS["institutions"]["website"]))

        # Multi-campus institution: one pin per campus, with its own label.
        campuses = CAMPUS_OVERRIDES.get(name)
        if campuses:
            for city_key, campus_country, label in campuses:
                coords = CITY_COORDS.get((city_key, campus_country))
                if not coords:
                    missing.add((city_key.title(), campus_country))
                    continue
                lat, lng, display_city = coords
                place(display_city, campus_country, lat, lng, label, url)
            continue

        city = (get_field_value(rec, FIELDS["institutions"]["city"]) or "").strip()
        if not city:
            continue
        coords = CITY_COORDS.get((city.lower(), country))
        if not coords:
            missing.add((city, country))
            continue
        lat, lng, display_city = coords
        place(display_city, country, lat, lng, name, url)

    for city, country in sorted(missing):
        print(f"  Partner map: no coordinates for {city}, {country} — pin omitted "
              f"(the institution still counts). Add it to CITY_COORDS.", file=sys.stderr)
    return list(by_city.values())


def script_json(value):
    """JSON to put inside a page's <script>.

    json.dumps leaves "</" as it is, so a name containing "</script>" would end
    the script early; "<\\/" reads the same to JavaScript.
    """
    return json.dumps(value, separators=(",", ":"), ensure_ascii=False).replace("</", "<\\/")


def render_map_page(template_text, markers):
    """Fill the map-only page (scripts/map_template.html) with the partner markers.

    map.html is the partner map alone, made to be embedded in other pages (the
    WordPress Credits page on wordpress.org frames it).
    """
    return template_text.replace("/*INST_MARKERS*/", script_json(markers))


def render_dashboard_page(template_text, data_blob, markers):
    """Fill the dashboard (scripts/template.html) with its figures and the partner markers."""
    page = template_text.replace("/*DATA_BLOB*/", script_json(data_blob))
    return page.replace("/*INST_MARKERS*/", script_json(markers))


def get_airtable_pat():
    """Get Airtable PAT from environment variable."""
    pat = os.environ.get("AIRTABLE_PAT")
    if not pat:
        raise ValueError("AIRTABLE_PAT environment variable not set")
    return pat


def fetch_all_records(base_id, table_id, field_ids, pat):
    """Fetch all records from an Airtable table (paginated).

    Requests only the fields the build needs. If Airtable rejects that with a
    422 — which is what happens when a requested field ID was deleted or renamed
    in the base — drop the field filter, log a warning, and refetch all fields
    so a single removed field degrades gracefully (it just reads as None via
    get_field_value) instead of failing the whole build.
    """
    url = f"{API_URL}/{base_id}/{table_id}"
    headers = {"Authorization": f"Bearer {pat}"}
    params = {"fields[]": field_ids, "returnFieldsByFieldId": "true", "pageSize": 100}

    all_records = []
    offset = None

    while True:
        if offset:
            params["offset"] = offset

        try:
            r = requests.get(url, headers=headers, params=params, timeout=10)
        except requests.RequestException as e:
            print(f"Error fetching {table_id}: {e}", file=sys.stderr)
            raise

        if r.status_code == 422 and "fields[]" in params:
            print(
                f"Warning: {table_id} rejected the requested field list (422) — a "
                f"mapped field was likely deleted or renamed in Airtable. Refetching "
                f"all fields so the build continues; tidy up FIELDS when convenient.",
                file=sys.stderr,
            )
            params.pop("fields[]")
            all_records = []
            offset = None
            continue

        try:
            r.raise_for_status()
        except requests.RequestException as e:
            print(f"Error fetching {table_id}: {e}", file=sys.stderr)
            raise

        data = r.json()
        all_records.extend(data.get("records", []))
        offset = data.get("offset")

        if not offset:
            break

    return all_records


# Airtable records that are separate rows but the SAME university, so the public
# "Partner institutions" figure counts the university once rather than counting
# rows. City Tech runs the program in two departments, each tracked on its own
# row with its own students and its own confirmation date — a deliberate record-
# keeping choice, not a duplicate to clean up. It is still one partner university.
#
# Keys are the Airtable name lowercased. Everything not listed here stands alone,
# so adding a university means adding its rows here and nothing else.
#
# This governs COUNTS only. The map still draws a pin per location, because the
# departments really are in different places and the map answers "where are our
# partners", not "how many". Deliberately separate from INSTITUTION_ALIASES
# inside main(), which answers a different question (which rows are the same
# partner for repeat-cohort purposes) and must not start moving public totals.
SAME_UNIVERSITY = {
    "cuny - new york city college of technology (communication design)":
        "CUNY - New York City College of Technology",
    "cuny - new york city college of technology (computer systems technology)":
        "CUNY - New York City College of Technology",
}


def canonical_institution(name):
    """The university a record belongs to, for counting purposes.

    Returns the canonical name when the record is one of several rows for the
    same university, otherwise the record's own name. Returns None for a blank
    name so callers can skip it the way they always have.
    """
    if not name:
        return None
    return SAME_UNIVERSITY.get(name.strip().lower(), title_case(name))


def title_case(text):
    """Convert to title case, preserving Spanish prepositions and acronyms."""
    if not text:
        return text

    spanish_lowercase = {"de", "del", "la", "las", "los", "el", "en", "y", "e", "al"}
    words = text.split()
    result = []

    for i, word in enumerate(words):
        # Keep acronyms in parentheses uppercase
        if "(" in word and ")" in word:
            result.append(word)
        # First word is always capitalized
        elif i == 0:
            result.append(word.capitalize())
        # Spanish prepositions lowercase (except first)
        elif word.lower() in spanish_lowercase:
            result.append(word.lower())
        else:
            result.append(word.capitalize())

    return " ".join(result)


def extract_wp_username(url):
    """Extract WordPress username from profile URL."""
    if not url:
        return None
    # Format: https://profiles.wordpress.org/username/
    if "profiles.wordpress.org" in url:
        parts = url.rstrip("/").split("/")
        return parts[-1] if parts else None
    return None


SEASON_ORDER = {"Winter": 0, "Spring": 1, "Summer": 2, "Fall": 3}


def get_cohort_from_date(date_str):
    """Determine cohort (Winter/Spring/Summer/Fall) from internship end date.

    Uses (month, day) boundaries for the northern-hemisphere seasons. Winter
    spans the year boundary and is named for the year it ends in (so an end
    date in Dec 2025 and one in Feb 2026 both fall in "Winter 2026").
    """
    if not date_str:
        return None

    try:
        # Parse date: YYYY-MM-DD (day optional)
        parts = date_str.split("-")
        year = int(parts[0])
        month = int(parts[1])
        day = int(parts[2]) if len(parts) > 2 else 15
    except (ValueError, IndexError):
        return None

    md = (month, day)
    # Winter: Dec 21 – Mar 19
    if md >= (12, 21) or md <= (3, 19):
        return f"Winter {year + 1}" if month == 12 else f"Winter {year}"
    # Spring: Mar 20 – Jun 20
    elif md <= (6, 20):
        return f"Spring {year}"
    # Summer: Jun 21 – Sep 21
    elif md <= (9, 21):
        return f"Summer {year}"
    # Fall: Sep 22 – Dec 20
    return f"Fall {year}"


def cohort_sort_key(cohort):
    """Sort key so cohorts order chronologically (year, then season)."""
    try:
        season, yr = cohort.rsplit(" ", 1)
        return (int(yr), SEASON_ORDER.get(season, 99))
    except (ValueError, AttributeError):
        return (9999, 99)


def parse_iso_date(s):
    """Parse an ISO date or datetime string to a datetime.date (or None)."""
    if not s or not isinstance(s, str) or len(s) < 10:
        return None
    try:
        return date(int(s[0:4]), int(s[5:7]), int(s[8:10]))
    except ValueError:
        return None


def month_key(d):
    """YYYY-MM bucket label for a date."""
    return f"{d.year:04d}-{d.month:02d}" if d else None


def get_field_value(record, field_id):
    """Safely get field value from Airtable record."""
    fields = record.get("fields", {})
    return fields.get(field_id)


def select_name(value):
    """Extract the display name from a single-select value (dict or str)."""
    if isinstance(value, dict):
        return value.get("name")
    return value


def status_key(value):
    """Normalize a select value for tolerant comparison (trim + casefold).

    This lets cosmetic Airtable renames (extra whitespace or capitalization
    changes) not silently break the build's status/stage matching. Compare
    against keys produced by this same function. Returns None when empty.
    """
    name = select_name(value)
    if not isinstance(name, str):
        return None
    return name.strip().casefold()


# One Polyglots row in the profile contributions timeline. The page and the
# timeline's AJAX endpoint render rows with the same markup.
POLYGLOTS_ROW_RE = re.compile(r'data-type="polyglots"[^>]*>.*?class="title-ln">(.*?)</div>', re.S)
TRANSLATION_ACTIVITY_RE = re.compile(r"(Suggested|Translated|Reviewed) (\d+) strings?")


def fetch_polyglots_rows(page_html):
    """Profile page HTML -> title text of every Polyglots timeline row.

    The page itself only renders the first page of the contributions timeline
    (all types mixed); older rows load through admin-ajax as the visitor pages
    back. Fetch the timeline filtered to Polyglots, page by page, so the totals
    cover the student's whole history rather than their most recent rows.

    If the page has no pager (a short timeline fits on one page) or the AJAX
    call fails, fall back to the rows on the page, which is what the build
    counted before.
    """
    page_rows = POLYGLOTS_ROW_RE.findall(page_html)
    nonce = re.search(r'data-tl-pager[^>]*?data-nonce="([^"]+)"', page_html, re.S)
    user_id = re.search(r'data-tl-pager[^>]*?data-user="(\d+)"', page_html, re.S)
    ajax = re.search(r'data-tl-pager[^>]*?data-ajax="([^"]+)"', page_html, re.S)
    if not (nonce and user_id and ajax):
        return page_rows, False

    rows = []
    page, max_pages = 1, 1
    while page <= max_pages:
        try:
            r = requests.get(
                ajax.group(1),
                params={"action": "wporg_p2_timeline", "user_id": user_id.group(1),
                        "filter": "polyglots", "page": page, "nonce": nonce.group(1)},
                timeout=15,
                headers={"User-Agent": "WPCredits-Dashboard/1.0",
                         "X-Requested-With": "XMLHttpRequest"},
            )
            data = r.json().get("data") if r.status_code == 200 else None
        except (requests.RequestException, ValueError):
            data = None
        if not isinstance(data, dict):
            return page_rows, True
        rows += POLYGLOTS_ROW_RE.findall(data.get("html") or "")
        max_pages = data.get("max_pages") or 1
        page += 1
        if page <= max_pages:
            time.sleep(0.2)
    return rows, False


def fetch_translation_stats(wp_username):
    """Fetch translation stats from a WordPress.org profile's full timeline.

    Sums the Polyglots timeline entries:
      - 'Suggested N string(s)'
      - 'Translated N string(s)'
      - 'Reviewed N string(s)'

    Returns dict: {suggested, translated, reviewed, total, partial, failed}.
    `partial` is True when the timeline could not be paged and only the
    profile page's own rows were counted; `failed` is True when the profile
    could not be fetched at all.

    PRIVACY: logs nothing itself. The build runs in a PUBLIC-repo Action whose
    logs are world-readable, and a username next to a count or an HTTP error is
    per-student data. The caller logs totals and failure counts instead.
    """
    empty = {"suggested": 0, "translated": 0, "reviewed": 0, "total": 0,
             "partial": False, "failed": False}
    if not wp_username:
        return empty

    url = f"https://profiles.wordpress.org/{wp_username}/"
    try:
        r = requests.get(url, timeout=15, headers={"User-Agent": "WPCredits-Dashboard/1.0"})
        if r.status_code != 200:
            return {**empty, "failed": True}
        html = r.text
    except requests.RequestException:
        return {**empty, "failed": True}

    rows, partial = fetch_polyglots_rows(html)
    counts = {"Suggested": 0, "Translated": 0, "Reviewed": 0}
    for row in rows:
        for kind, n in TRANSLATION_ACTIVITY_RE.findall(row):
            counts[kind] += int(n)

    suggested, translated, reviewed = counts["Suggested"], counts["Translated"], counts["Reviewed"]
    total = suggested + translated + reviewed
    return {"suggested": suggested, "translated": translated, "reviewed": reviewed,
            "total": total, "partial": partial, "failed": False}


# Statuses that do NOT count as a participant. Everything else does.
#
# This used to be an allowlist of the four in-programme statuses, which
# silently under-counts every time a track is added: the status field encodes
# WHICH track a student is on (see WPCPM_Program::track()), so "Developer
# Track" and "Designer Track" were both missing and 20 real students were
# dropped from the public figures. More tracks are coming, and Track Builder
# (1.100.0) lets a manager add one with no code change at all.
#
# A denylist is the polarity that survives that: a new track is automatically
# "not one of these" and counts from day one. The states below are stable —
# they are stages and outcomes, not programmes — and ACTIVE_STATUSES_SEEN
# below logs every status actually counted as a participant, so a genuinely
# new *outcome* (which a denylist would silently count) shows up in the build
# log as a named line instead of an unexplained jump. That log is the only
# thing standing behind this polarity: a new non-participant outcome needs
# adding here by hand, and the log is where it becomes visible.
#
# NOTE: keep in sync with `nonParticipantStatuses` in scripts/template.html.
NON_PARTICIPANT_STATUSES = {
    "Interested",          # never started
    "Dropped out",
    "Not moving forward",
    "Paused",              # still the mentor's student, but not progressing
    "Fail",
    "SPAM",
}
GRADUATE_STATUS = "Graduate"
NON_PARTICIPANT_STATUS_KEYS = {status_key(s) for s in NON_PARTICIPANT_STATUSES}
# The in-programme statuses known to this build. Every one of these is a
# participant; the list exists only so that a status which is in NEITHER
# list can be detected, because such a status is unclassifiable: the build
# cannot tell a new TRACK (should count) from a new OUTCOME (should not).
#
# Getting that wrong silently is what this whole area has already cost
# once — an allowlist dropped two tracks and under-counted the public
# figures by 20 for weeks.
#
# An unclassifiable status is therefore assumed to be a NEW TRACK and
# counted as a participant, and the build WARNS loudly rather than failing
# (see UNKNOWN_STATUSES below). That is a deliberate choice: the numbers
# stay fresh and a new track needs no code change to be counted, at the
# cost of a genuinely new *outcome* being over-counted until someone adds
# it to NON_PARTICIPANT_STATUSES. The warning is what makes that visible.
#
# ADDING A TRACK: nothing here is required for it to count. Adding its
# status below only silences the warning, which is worth doing so the
# warning keeps meaning "something new appeared".
PARTICIPANT_STATUSES = {
    "In Sensei",
    "In Sensei Self-onboarding",
    "In Sensei 50h",
    "Pending graduation",
    "Developer Track",
    "Designer Track",
    "Intro to Contribution",
    "Foundations Track",
    "Foundations Track Haaga-Helia",
    # Both already exist as Airtable choices. "Social Impact" takes its first
    # students in December 2026; "Translator Track" has none yet. Listing them
    # now changes no count — this set only decides whether a status is WARNED
    # about — but it keeps the warning meaning "something genuinely new".
    # NOTE: the status is "Social Impact", with no "Track", though the programme
    # is spoken of as the Social Impact Track.
    "Social Impact",
    "Translator Track",
}
PARTICIPANT_STATUS_KEYS = {status_key(s) for s in PARTICIPANT_STATUSES}

# Statuses of students who never started the program. Everyone else with a
# status has joined — including those who later dropped out, paused or failed.
# This single predicate feeds both "Students who have joined to date" and the
# growth chart, so the two can no longer disagree (they did: the chart kept an
# allowlist that missed the newer tracks, and read 893 against the card's 1034).
NEVER_STARTED_STATUSES = {"Interested", "Not moving forward", "SPAM"}
NEVER_STARTED_STATUS_KEYS = {status_key(s) for s in NEVER_STARTED_STATUSES}


def has_joined(status_n):
    """True when a normalized status (see status_key) means the student started."""
    return bool(status_n) and status_n not in NEVER_STARTED_STATUS_KEYS


def main():
    """Build the dashboard data blob."""
    pat = get_airtable_pat()

    print("Fetching Airtable data...", file=sys.stderr)

    # Fetch all tables
    students_reports_records = fetch_all_records(
        BASE_ID, TABLES["students_reports"],
        list(FIELDS["students_reports"].values()), pat
    )
    students_records = fetch_all_records(
        BASE_ID, TABLES["students"],
        list(FIELDS["students"].values()), pat
    )
    mentors_records = fetch_all_records(
        BASE_ID, TABLES["mentors"],
        list(FIELDS["mentors"].values()), pat
    )
    institutions_records = fetch_all_records(
        BASE_ID, TABLES["institutions"],
        list(FIELDS["institutions"].values()), pat
    )
    sponsors_records = fetch_all_records(
        BASE_ID, TABLES["sponsors"],
        list(FIELDS["sponsors"].values()), pat
    )
    languages_records = fetch_all_records(
        BASE_ID, TABLES["languages"],
        list(FIELDS["languages"].values()), pat
    )
    contribution_areas_records = fetch_all_records(
        BASE_ID, TABLES["contribution_areas"],
        list(FIELDS["contribution_areas"].values()), pat
    )
    countries_records = fetch_all_records(
        BASE_ID, TABLES["countries"],
        list(FIELDS["countries"].values()), pat
    )
    lessons_records = fetch_all_records(
        BASE_ID, TABLES["lessons"],
        list(FIELDS["lessons"].values()), pat
    )
    feedback_records = fetch_all_records(
        BASE_ID, TABLES["feedback"],
        list(FIELDS["feedback"].values()), pat
    )

    print(f"Fetched {len(students_reports_records)} student reports", file=sys.stderr)
    print(f"Fetched {len(mentors_records)} mentors", file=sys.stderr)

    # Build lookup tables
    institutions_lookup = {}
    confirmed_institutions = set()
    for rec in institutions_records:
        inst_id = rec["id"]
        name = get_field_value(rec, FIELDS["institutions"]["name"])
        stage = select_name(get_field_value(rec, FIELDS["institutions"]["current_stage"]))
        if name:
            institutions_lookup[inst_id] = {"name": title_case(name), "stage": stage}
            if status_key(stage) == "confirmed":
                # Counted by university, not by row: two rows for the same
                # university collapse to one entry in this set.
                confirmed_institutions.add(canonical_institution(name))

    sponsors_lookup = {}
    for rec in sponsors_records:
        sponsor_id = rec["id"]
        name = get_field_value(rec, FIELDS["sponsors"]["company_name"])
        if name:
            sponsors_lookup[sponsor_id] = {"name": title_case(name)}

    languages_lookup = {}
    for rec in languages_records:
        lang_id = rec["id"]
        name = get_field_value(rec, FIELDS["languages"]["name"])
        if name:
            languages_lookup[lang_id] = {"name": title_case(name)}

    contribution_areas_lookup = {}
    for rec in contribution_areas_records:
        area_id = rec["id"]
        name = get_field_value(rec, FIELDS["contribution_areas"]["name"])
        if name:
            contribution_areas_lookup[area_id] = {"name": title_case(name)}

    countries_lookup = {}
    for rec in countries_records:
        country_id = rec["id"]
        name = get_field_value(rec, FIELDS["countries"]["name"])
        if name:
            countries_lookup[country_id] = {"name": title_case(name)}

    # Build students mappings for field-of-study cross-reference. Email is the
    # reliable join key (the two tables store names in different formats — e.g.
    # "Erick Marin Monge" vs "MARIN MONGE ERICK BERNARDO"), so we match on email
    # first and fall back to normalized name.
    students_by_name = {}
    students_by_email = {}
    for rec in students_records:
        name = get_field_value(rec, FIELDS["students"]["full_name"])
        if name:
            normalized = " ".join(name.strip().lower().split())
            students_by_name[normalized] = rec
        email = get_field_value(rec, FIELDS["students"]["email"])
        if email:
            students_by_email[email.strip().lower()] = rec

    # Statuses held by a real student that match neither list, nor Graduate.
    # Populated in the loop and reported after it. A status choice that merely
    # EXISTS in Airtable with no students on it never fires this: the trigger
    # is a student actually holding it.
    UNKNOWN_STATUSES = {}
    # Every status seen that is neither a known non-participant nor Graduate —
    # i.e. treated as an active participant. Reported after the loop so a new
    # track shows up as a named line rather than an unexplained jump in the
    # counts. Status names are not personal data.
    ACTIVE_STATUSES_SEEN = {}
    GRADUATE_STATUS_KEY = status_key(GRADUATE_STATUS)
    DROPOUT_KEY = status_key("Dropped out")
    NOT_MOVING_FORWARD_KEY = status_key("Not moving forward")

    # Institutions tracked separately in Airtable (for reasons unrelated to this
    # dashboard) that are the same partner for repeat-cohort purposes.
    # Keys are lowercased: names reach us through title_case(), which does not
    # preserve acronyms ("CNM Ingenuity" -> "Cnm Ingenuity"), so match loosely.
    INSTITUTION_ALIASES = {
        "cnm ingenuity": "Central New Mexico Community College",
    }

    # Process students
    students = []
    institutions_set = set()
    team_distribution = {}
    active_count = 0
    graduate_count = 0
    dropout_count = 0
    joined_count = 0  # every student who started, whatever happened after
    not_moving_forward_count = 0
    total_hours = 0
    field_of_study_stats = {}
    country_from_mentor = {}  # Track which students have which country via mentor
    # Contributions-tab metrics
    first_contributions = 0
    event_participants = 0
    sites_created = 0
    inst_quarters = {}   # institution name -> set of (year, quarter) students started in

    for rec in students_reports_records:
        name = get_field_value(rec, FIELDS["students_reports"]["name"])
        status_obj = get_field_value(rec, FIELDS["students_reports"]["status"])
        hours = get_field_value(rec, FIELDS["students_reports"]["hours"]) or 0
        wp_profile = get_field_value(rec, FIELDS["students_reports"]["wp_profile"])
        internship_end_date = get_field_value(rec, FIELDS["students_reports"]["internship_end_date"])
        lessons_ids = get_field_value(rec, FIELDS["students_reports"]["lessons"]) or []
        teams_ids = get_field_value(rec, FIELDS["students_reports"]["teams"]) or []

        # Count completed Learn courses from grade columns (non-empty = completed)
        grade_fields = [
            "grade_open_source", "grade_decisions", "grade_etiquette",
            "grade_voice", "grade_conflict", "grade_beginner_user",
            "grade_intermediate_user", "grade_advanced_user",
            "grade_beginner_dev", "grade_intermediate_theme",
            "grade_beginner_designer",
        ]
        completed_courses = sum(
            1 for gf in grade_fields
            if get_field_value(rec, FIELDS["students_reports"][gf]) is not None
        )

        if not name:
            continue

        # Parse status (keep original for display; normalized key for matching)
        status = select_name(status_obj)
        status_n = status_key(status_obj)

        # Tally exits before filtering them out. These are kept distinct:
        #  - "Dropped out" = student started the program and then left (a true dropout).
        #  - "Not moving forward" = expressed interest or was added by a teacher but
        #    never actually started; NOT a dropout.
        if has_joined(status_n):
            joined_count += 1
        if status_n == DROPOUT_KEY:
            dropout_count += 1
        elif status_n == NOT_MOVING_FORWARD_KEY:
            not_moving_forward_count += 1

        # Contributions-tab metrics, counted across all reports (an artifact like a
        # first contribution / site / event stands even if the student later left).
        if get_field_value(rec, FIELDS["students_reports"]["first_contribution"]):
            first_contributions += 1
        if get_field_value(rec, FIELDS["students_reports"]["event_url"]):
            event_participants += 1
        if get_field_value(rec, FIELDS["students_reports"]["website_url"]):
            sites_created += 1
        # Repeat cohorts: the distinct year-quarters each school enrolled students in.
        # Resolve the start date with the same cascade the growth chart uses — the
        # Students "Start Date" is the best source but ~18 reports have no match, and
        # dropping those silently lost a school that had in fact run a second cohort.
        fc_email = get_field_value(rec, FIELDS["students_reports"]["email"])
        fc_srec = students_by_email.get(fc_email.strip().lower()) if fc_email else None
        fc_inst = get_field_value(rec, FIELDS["students_reports"]["institution"]) or []
        if fc_inst and fc_inst[0] in institutions_lookup:
            fc_sd = (
                (parse_iso_date(get_field_value(fc_srec, FIELDS["students"]["start_date"])) if fc_srec else None)
                or parse_iso_date(get_field_value(rec, FIELDS["students_reports"]["internship_start_date"]))
                or parse_iso_date(rec.get("createdTime"))
            )
            if fc_sd:
                fc_name = institutions_lookup[fc_inst[0]]["name"]
                fc_name = INSTITUTION_ALIASES.get(fc_name.strip().lower(), fc_name)
                inst_quarters.setdefault(fc_name, set()).add((fc_sd.year, (fc_sd.month - 1) // 3))

        # A blank status is not a participant. The old allowlist skipped these
        # implicitly (None was simply not in the set); a denylist would let them
        # through, so they are excluded explicitly.
        if not status_n:
            continue
        # Skip non-participants (Interested, Not moving forward, SPAM, Dropped
        # out, Paused, Fail). Everything else is a participant, so a newly added
        # track counts immediately instead of being silently dropped.
        if status_n in NON_PARTICIPANT_STATUS_KEYS:
            continue
        if status_n != GRADUATE_STATUS_KEY:
            name = select_name(get_field_value(rec, FIELDS["students_reports"]["status"]))
            if isinstance(name, str) and name.strip():
                ACTIVE_STATUSES_SEEN[name.strip()] = ACTIVE_STATUSES_SEEN.get(name.strip(), 0) + 1
                # Neither a declared participant status nor a known
                # non-participant: unclassifiable, so record it and fail after
                # the loop rather than guessing.
                if status_n not in PARTICIPANT_STATUS_KEYS:
                    UNKNOWN_STATUSES[name.strip()] = UNKNOWN_STATUSES.get(name.strip(), 0) + 1

        # Determine if graduate
        is_graduate = status_n == GRADUATE_STATUS_KEY

        # Get institution
        institution_ids = get_field_value(rec, FIELDS["students_reports"]["institution"]) or []
        institution_name = None
        if institution_ids:
            inst_id = institution_ids[0]  # Take first
            if inst_id in institutions_lookup:
                institution_name = institutions_lookup[inst_id]["name"]
                institutions_set.add(institution_name)

        # Get teams
        teams = []
        for team_id in teams_ids:
            if team_id in contribution_areas_lookup:
                team_name = contribution_areas_lookup[team_id]["name"]
                teams.append(team_name)
                team_distribution[team_name] = team_distribution.get(team_name, 0) + 1

        # Get cohort
        cohort = get_cohort_from_date(internship_end_date)

        # Get field of study (cross-reference with Students table). Match on email
        # first (reliable), then fall back to normalized name.
        field_of_study = None
        report_email = get_field_value(rec, FIELDS["students_reports"]["email"])
        email_key = report_email.strip().lower() if report_email else ""
        name_normalized = " ".join(name.strip().lower().split()) if name else ""
        student_rec = students_by_email.get(email_key) or students_by_name.get(name_normalized)
        if student_rec:
            fos_obj = get_field_value(student_rec, FIELDS["students"]["field_of_study"])
            if fos_obj and isinstance(fos_obj, dict):
                field_of_study = fos_obj.get("name")
            elif isinstance(fos_obj, str):
                field_of_study = fos_obj

        # Count statistics
        if is_graduate:
            graduate_count += 1
        else:
            active_count += 1

        total_hours += hours

        # Track field of study stats
        if field_of_study:
            if field_of_study not in field_of_study_stats:
                field_of_study_stats[field_of_study] = {"active": 0, "graduated": 0}
            if is_graduate:
                field_of_study_stats[field_of_study]["graduated"] += 1
            else:
                field_of_study_stats[field_of_study]["active"] += 1

        student_data = {
            "name": title_case(name),
            "status": status,
            "hours": int(hours),
            "institution": institution_name,
            "teams": teams,
            "wp_profile": wp_profile,
            "wp_username": extract_wp_username(wp_profile),
            "is_graduate": is_graduate,
            "courses": completed_courses + (1 if is_graduate else 0),  # +1 for WP Credits course
            "fieldOfStudy": field_of_study,
            "cohort": cohort,
        }
        students.append(student_data)

    # A status held by a real student that this build cannot classify is assumed
    # to be a NEW TRACK and counted as a participant, so the figures stay fresh
    # and a new track needs no code change. The build does not fail.
    #
    # The risk this accepts: a new *outcome* (a "Withdrawn", an "On hold") is
    # over-counted as an active participant until someone declares it. The only
    # thing standing against that is this warning, so it is made as loud as the
    # medium allows — a GitHub Actions ::warning:: annotation surfaces it on the
    # run's summary page, not just in the log nobody opens.
    if UNKNOWN_STATUSES:
        _listing = "\n".join(
            f"    {name!r}: {n} student(s)"
            for name, n in sorted(UNKNOWN_STATUSES.items(), key=lambda kv: -kv[1])
        )
        _names = ", ".join(sorted(UNKNOWN_STATUSES))
        # Rendered as a warning box on the workflow run page. Harmless text when
        # run outside Actions. Newlines must be escaped as %0A in annotations.
        print(
            f"::warning title=Unrecognised student status::{_names} — counted as "
            "active participant(s) in the published figures. If any of these is "
            "an OUTCOME rather than a track, the public numbers are now too high "
            "until it is added to NON_PARTICIPANT_STATUSES in "
            "scripts/build_dashboard.py and to nonParticipantStatuses in "
            "scripts/template.html.",
            file=sys.stdout,
        )
        print(
            "\n"
            "WARNING: unrecognised student status — counted as a participant\n"
            "\n"
            f"{_listing}\n"
            "\n"
            "  Real students hold the status(es) above, but they are declared\n"
            "  neither a participant nor a non-participant. They have been\n"
            "  COUNTED AS ACTIVE PARTICIPANTS, on the assumption that a status\n"
            "  nobody declared is a newly added track.\n"
            "\n"
            "  If it is a new TRACK  -> add it to PARTICIPANT_STATUSES in\n"
            "                           scripts/build_dashboard.py. The count is\n"
            "                           already right; this only silences the\n"
            "                           warning.\n"
            "  If it is an OUTCOME   -> THE PUBLISHED NUMBERS ARE NOW TOO HIGH.\n"
            "                           Add it to NON_PARTICIPANT_STATUSES in\n"
            "                           scripts/build_dashboard.py AND to\n"
            "                           nonParticipantStatuses in\n"
            "                           scripts/template.html, then re-run.",
            file=sys.stderr,
        )

    # Sort students by name
    students.sort(key=lambda s: s["name"])

    # Fetch translation stats from WordPress.org profiles
    print("Fetching translation stats from WordPress.org profiles...", file=sys.stderr)
    translation_totals_agg = {"suggested": 0, "translated": 0, "reviewed": 0, "total": 0}
    profiles_fetched = 0
    profiles_partial = 0
    profiles_failed = 0
    profiles_with_strings = 0
    for student in students:
        wp_username = student.get("wp_username")
        if wp_username:
            stats = fetch_translation_stats(wp_username)
            profiles_partial += stats["partial"]
            profiles_failed += stats["failed"]
            # Throttle to avoid rate limiting (200ms between requests)
            profiles_fetched += 1
            if profiles_fetched % 5 == 0:
                time.sleep(1)
            else:
                time.sleep(0.2)
        else:
            stats = {"suggested": 0, "translated": 0, "reviewed": 0, "total": 0}

        student["suggested"] = stats["suggested"]
        student["translated"] = stats["translated"]
        student["reviewed"] = stats["reviewed"]
        student["total_strings"] = stats["total"]

        translation_totals_agg["suggested"] += stats["suggested"]
        translation_totals_agg["translated"] += stats["translated"]
        translation_totals_agg["reviewed"] += stats["reviewed"]
        translation_totals_agg["total"] += stats["total"]

        if stats["total"] > 0:
            profiles_with_strings += 1

    # Counts only, never usernames: the Action log is public.
    agg = translation_totals_agg
    print(f"Translation totals: {agg['total']} strings from {profiles_fetched} profiles "
          f"({agg['suggested']}s/{agg['translated']}t/{agg['reviewed']}r; "
          f"{profiles_with_strings} profiles with translation activity)", file=sys.stderr)
    if profiles_failed:
        print(f"  WARNING: {profiles_failed} profiles could not be fetched and count as 0",
              file=sys.stderr)
    if profiles_partial:
        # A jump here means the timeline endpoint changed and the totals are
        # back to page one only.
        print(f"  WARNING: {profiles_partial} profiles counted from page one only "
              f"(timeline paging failed)", file=sys.stderr)

    # Which statuses were counted as active participants. A track added in
    # Airtable appears here on the first build after it, so a change in the
    # public counts is always explainable. Status names carry no personal data.
    print("Active participant statuses counted this build:", file=sys.stderr)
    for _name, _n in sorted(ACTIVE_STATUSES_SEEN.items(), key=lambda kv: -kv[1]):
        # Flag the undeclared ones here too, so this list can be read on its own
        # without knowing a warning was printed several hundred lines earlier.
        _flag = "   <-- UNDECLARED, assumed to be a new track" if _name in UNKNOWN_STATUSES else ""
        print(f"  {_name}: {_n}{_flag}", file=sys.stderr)

    # Process mentors
    mentors = []
    active_mentors = 0
    vetted_mentors = 0  # Vetted but not yet active (pipeline)
    mentor_countries = {}

    for rec in mentors_records:
        name = get_field_value(rec, FIELDS["mentors"]["full_name"])
        status_obj = get_field_value(rec, FIELDS["mentors"]["status"])
        country_ids = get_field_value(rec, FIELDS["mentors"]["country"]) or []
        wp_profile = get_field_value(rec, FIELDS["mentors"]["wp_profile"])
        languages_ids = get_field_value(rec, FIELDS["mentors"]["languages"]) or []
        student_report_ids = get_field_value(rec, FIELDS["mentors"]["student_reports"]) or []
        sponsored_obj = get_field_value(rec, FIELDS["mentors"]["sponsored"])
        sponsor_company = get_field_value(rec, FIELDS["mentors"]["sponsor_company"])

        if not name:
            continue

        # Parse status (normalized key for tolerant matching)
        status_n = status_key(status_obj)

        # Count vetted-but-not-yet-active mentors as a separate pipeline metric.
        if status_n == status_key("Vetted - positive"):
            vetted_mentors += 1

        # Only include currently-active mentors in the displayed list/count.
        if status_n != status_key("Active"):
            continue

        active_mentors += 1

        # Resolve linked Countries records to names (a mentor may span several).
        countries = [
            countries_lookup[cid]["name"]
            for cid in country_ids
            if cid in countries_lookup
        ]
        country_normalized = ", ".join(countries) if countries else None
        for cname in countries:
            mentor_countries[cname] = mentor_countries.get(cname, 0) + 1

        # Resolve languages
        languages = []
        for lang_id in languages_ids:
            if lang_id in languages_lookup:
                lang_name = languages_lookup[lang_id]["name"]
                languages.append(lang_name)

        # Resolve student reports to get student names
        active_students = []
        grad_students = []
        for sr_id in student_report_ids:
            # Find this student report in our list
            for sr in students_reports_records:
                if sr["id"] == sr_id:
                    student_name = get_field_value(sr, FIELDS["students_reports"]["name"])
                    wp_prof = get_field_value(sr, FIELDS["students_reports"]["wp_profile"])
                    wp_user = extract_wp_username(wp_prof)
                    sr_status = get_field_value(sr, FIELDS["students_reports"]["status"])
                    sr_is_grad = status_key(sr_status) == status_key("Graduate")

                    if student_name:
                        student_entry = {
                            "name": title_case(student_name),
                            "wp_username": wp_user,
                        }
                        if sr_is_grad:
                            grad_students.append(student_entry)
                        else:
                            active_students.append(student_entry)
                    break

        # Parse sponsored
        sponsored = status_key(sponsored_obj) == status_key("Yes")

        # Get sponsor companies
        companies = []
        if sponsor_company:
            companies.append(sponsor_company)

        mentor_data = {
            "name": title_case(name),
            "country_normalized": country_normalized,
            "country": country_normalized,
            "wp_profile": wp_profile,
            "wp_username": extract_wp_username(wp_profile),
            "languages": languages,
            "activeCount": len(active_students),
            "gradCount": len(grad_students),
            "activeStudents": active_students,
            "gradStudents": grad_students,
            "sponsored": sponsored,
            "companies": companies,
        }
        mentors.append(mentor_data)

    # Sort mentors by name
    mentors.sort(key=lambda m: m["name"])

    # Count approved sponsors from the Sponsors table (the source of truth).
    approved_sponsors = 0
    for rec in sponsors_records:
        if status_key(get_field_value(rec, FIELDS["sponsors"]["status"])) == status_key("Approved"):
            approved_sponsors += 1

    # Count confirmed partner institutions by country (resolved via Countries table).
    # Counted by university, like partnerInstitutions above, so the per-country
    # figures always sum to the headline count instead of drifting one apart.
    inst_countries = {}
    seen_country_universities = set()
    for rec in institutions_records:
        if status_key(get_field_value(rec, FIELDS["institutions"]["current_stage"])) != "confirmed":
            continue
        canonical = canonical_institution(get_field_value(rec, FIELDS["institutions"]["name"]))
        if not canonical:
            continue
        country_ids = get_field_value(rec, FIELDS["institutions"]["country"]) or []
        for cid in country_ids:
            if cid in countries_lookup:
                cname = countries_lookup[cid]["name"]
                if (canonical, cname) in seen_country_universities:
                    continue
                seen_country_universities.add((canonical, cname))
                inst_countries[cname] = inst_countries.get(cname, 0) + 1

    # --- Growth over time (monthly: students joining vs graduating) ---
    # Form 3 (end-of-program) submission dates, keyed by Lessons record id.
    form3_date_by_lesson = {}
    for rec in lessons_records:
        is_form3 = any(
            get_field_value(rec, FIELDS["lessons"][f]) is not None
            for f in ("f3_impact", "f3_recommend", "f3_keep")
        )
        if is_form3:
            d = parse_iso_date(rec.get("createdTime"))
            if d:
                form3_date_by_lesson[rec["id"]] = d

    current_month = month_key(date.today())

    joined_by_month = {}
    graduated_by_month = {}
    for rec in students_reports_records:
        status_n = status_key(get_field_value(rec, FIELDS["students_reports"]["status"]))
        # Same predicate as the "Students who have joined to date" card.
        if not has_joined(status_n):
            continue
        created = parse_iso_date(rec.get("createdTime"))

        # Intake month, most reliable source first: the student's "Start Date"
        # (Students table, matched by email), then the report's Internship Start
        # Date, then the record's creation month.
        report_email = get_field_value(rec, FIELDS["students_reports"]["email"])
        student_rec = students_by_email.get(report_email.strip().lower()) if report_email else None
        start_date = (
            (parse_iso_date(get_field_value(student_rec, FIELDS["students"]["start_date"])) if student_rec else None)
            or parse_iso_date(get_field_value(rec, FIELDS["students_reports"]["internship_start_date"]))
            or created
        )
        mk = month_key(start_date)
        if mk and mk <= current_month:  # never show future sign-ups
            joined_by_month[mk] = joined_by_month.get(mk, 0) + 1

        # Graduations: "Graduated on" (future field) -> Form 3 date -> end date.
        if status_n == GRADUATE_STATUS_KEY:
            lesson_ids = get_field_value(rec, FIELDS["students_reports"]["lessons"]) or []
            f3 = [form3_date_by_lesson[lid] for lid in lesson_ids if lid in form3_date_by_lesson]
            grad_date = min(f3) if f3 else parse_iso_date(
                get_field_value(rec, FIELDS["students_reports"]["internship_end_date"]))
            mk = month_key(grad_date)
            if mk and mk <= current_month:
                graduated_by_month[mk] = graduated_by_month.get(mk, 0) + 1

    # The program's first cohort started in September 2025. A single earlier,
    # mis-dated record would otherwise stretch the timeline back across ~two empty
    # years, so the growth chart begins at the program start and the cumulative
    # line counts from there.
    PROGRAM_START_MONTH = "2025-09"
    joined_by_month = {k: v for k, v in joined_by_month.items() if k >= PROGRAM_START_MONTH}
    graduated_by_month = {k: v for k, v in graduated_by_month.items() if k >= PROGRAM_START_MONTH}

    # Continuous monthly series from the program start through the current month,
    # filling empty months with zeros so the timeline has no gaps.
    growth = {"months": [], "joined": [], "graduated": [], "cumulativeJoined": []}
    all_months = set(joined_by_month) | set(graduated_by_month)
    if all_months:
        y, m = int(min(all_months)[:4]), int(min(all_months)[5:7])
        cy, cm = int(current_month[:4]), int(current_month[5:7])
        cum = 0
        while (y, m) <= (cy, cm):
            mk = f"{y:04d}-{m:02d}"
            cum += joined_by_month.get(mk, 0)
            growth["months"].append(mk)
            growth["joined"].append(joined_by_month.get(mk, 0))
            growth["graduated"].append(graduated_by_month.get(mk, 0))
            growth["cumulativeJoined"].append(cum)
            m = m + 1 if m < 12 else 1
            y = y if m != 1 else y + 1

    # The chart's running total and the card count the same students; the only
    # legitimate difference is a record dated before PROGRAM_START_MONTH or in
    # the future, which the chart leaves out. Anything larger means the two
    # definitions have drifted apart again.
    _chart_total = growth["cumulativeJoined"][-1] if growth["cumulativeJoined"] else 0
    if _chart_total != joined_count:
        print(
            f"::warning title=Joined-to-date mismatch::card says {joined_count}, "
            f"growth chart total is {_chart_total}. Expect only records dated "
            f"before {PROGRAM_START_MONTH} or in the future to differ.",
            file=sys.stderr,
        )

    # --- Partner network growth (cumulative confirmed institutions by month) ---
    # Uses each institution's real "Confirmed on" date (falling back to the
    # record's createdTime if it's ever empty), aligned to the same
    # PROGRAM_START_MONTH as the student chart. Partners confirmed before launch
    # are counted into the starting cumulative (founding partners), not dropped.
    # Counted by university, like the headline figure, so this line ends at the
    # same number the Partner institutions card shows. A university whose
    # departments were confirmed on different dates joins the chart on the
    # EARLIEST of them: that is when the partnership actually began.
    confirmed_on_by_university = {}
    for rec in institutions_records:
        stage = select_name(get_field_value(rec, FIELDS["institutions"]["current_stage"]))
        if status_key(stage) != "confirmed":
            continue
        canonical = canonical_institution(get_field_value(rec, FIELDS["institutions"]["name"]))
        if not canonical:
            continue
        cdate = (parse_iso_date(get_field_value(rec, FIELDS["institutions"]["confirmed_on"]))
                 or parse_iso_date(rec.get("createdTime")))
        if not cdate:
            continue
        earlier = confirmed_on_by_university.get(canonical)
        if earlier is None or cdate < earlier:
            confirmed_on_by_university[canonical] = cdate

    inst_added_by_month = {}
    inst_pre_floor = 0
    for cdate in confirmed_on_by_university.values():
        cmk = month_key(cdate)
        if cmk < PROGRAM_START_MONTH:
            inst_pre_floor += 1
        else:
            inst_added_by_month[cmk] = inst_added_by_month.get(cmk, 0) + 1

    inst_growth = {"months": [], "added": [], "cumulative": []}
    if inst_added_by_month or inst_pre_floor:
        y, m = int(PROGRAM_START_MONTH[:4]), int(PROGRAM_START_MONTH[5:7])
        cy, cm = int(current_month[:4]), int(current_month[5:7])
        cum = inst_pre_floor
        while (y, m) <= (cy, cm):
            mk = f"{y:04d}-{m:02d}"
            cum += inst_added_by_month.get(mk, 0)
            inst_growth["months"].append(mk)
            inst_growth["added"].append(inst_added_by_month.get(mk, 0))
            inst_growth["cumulative"].append(cum)
            m = m + 1 if m < 12 else 1
            y = y if m != 1 else y + 1

    # --- Student feedback (aggregate, experience-only; no individuals) ---
    def _rating_avg(field):
        vals = [get_field_value(r, FIELDS["feedback"][field]) for r in feedback_records]
        vals = [v for v in vals if isinstance(v, (int, float))]
        return {"avg": round(sum(vals) / len(vals), 1), "n": len(vals)} if vals else {"avg": None, "n": 0}

    def _pct_positive(field, positive_keys):
        keys = [status_key(get_field_value(r, FIELDS["feedback"][field])) for r in feedback_records]
        keys = [k for k in keys if k]
        if not keys:
            return {"pct": None, "n": 0}
        pos = sum(1 for k in keys if k in positive_keys)
        return {"pct": round(100 * pos / len(keys)), "n": len(keys)}

    # Confidence distribution over the four real options (junk options ignored).
    CONF_LABELS = {
        "very confident": "Very confident",
        "confident": "Confident",
        "neutral": "Neutral",
        "not very confident": "Not very confident",
    }
    conf_counts = {label: 0 for label in CONF_LABELS.values()}
    conf_n = 0
    for r in feedback_records:
        k = status_key(get_field_value(r, FIELDS["feedback"]["confidence"]))
        if k in CONF_LABELS:
            conf_counts[CONF_LABELS[k]] += 1
            conf_n += 1

    feedback = {
        # NOTE: deliberately no overall "responses" count. len(feedback_records)
        # counts ROWS in the Feedback table, and a row is pre-created for every
        # student whether or not they ever answer — so it ran ~3-4x higher than
        # any question's real response count and overstated the sample. Each
        # metric now carries its own n, which is the only honest denominator.
        "ratings": {
            "ease": _rating_avg("ease"),
            "satisfaction": _rating_avg("satisfaction"),
            "impact": _rating_avg("impact"),
        },
        "recommend": _pct_positive("recommend", {"likely"}),
        "keep": _pct_positive("keep", {"likely"}),
        "confidence": {"dist": conf_counts, "n": conf_n},
    }

    # % of schools that repeat cohorts (students starting in >= 2 distinct
    # year-quarters).
    #
    # Schools whose *first* cohort is the quarter we're currently in are excluded
    # from the denominator: they have not yet had the opportunity to return, so
    # counting them as non-repeats understates partner retention.
    _today = date.today()
    _current_quarter = (_today.year, (_today.month - 1) // 3)
    eligible_quarters = {
        name: qs for name, qs in inst_quarters.items()
        if qs and min(qs) < _current_quarter
    }
    repeat_total = len(eligible_quarters)
    repeat_count = sum(1 for qs in eligible_quarters.values() if len(qs) >= 2)
    repeat_schools = {
        "pct": round(100 * repeat_count / repeat_total) if repeat_total else None,
        "count": repeat_count, "total": repeat_total,
        # Schools too new to have repeated yet, excluded from the ratio above.
        "tooNew": len(inst_quarters) - repeat_total,
    }
    # Average month-over-month growth in students since launch (compound rate
    # over the cumulative-joined series). A single honest momentum number for the
    # Scale row; None until there are at least two months to compare.
    _cum = growth["cumulativeJoined"]
    avg_monthly_growth = None
    if len(_cum) >= 2 and _cum[0] > 0:
        n_intervals = len(_cum) - 1
        avg_monthly_growth = round(((_cum[-1] / _cum[0]) ** (1 / n_intervals) - 1) * 100)

    # Build global stats
    global_stats = {
        "activeStudents": active_count,
        "studentsJoined": joined_count,
        "avgMonthlyGrowth": avg_monthly_growth,
        "graduates": graduate_count,
        "dropouts": dropout_count,
        "notMovingForward": not_moving_forward_count,
        "totalHours": round(total_hours),
        "partnerInstitutions": len(confirmed_institutions),
        "sponsorCount": approved_sponsors,
        "activeMentors": active_mentors,
        "vettedMentors": vetted_mentors,
        "teamDistribution": team_distribution,
        "totalCourses": sum(s["courses"] for s in students),
        "instCountries": inst_countries,
        "mentorCountries": mentor_countries,
        "fieldOfStudy": field_of_study_stats,
        "firstContributions": first_contributions,
        "eventParticipants": event_participants,
        "sitesCreated": sites_created,
        "repeatSchools": repeat_schools,
    }

    # Translation totals from WordPress.org profile scraping
    translation_totals = translation_totals_agg

    # Sorted, chronological list of cohorts for the filter dropdowns.
    cohorts_list = sorted(
        {s["cohort"] for s in students if s.get("cohort")},
        key=cohort_sort_key,
    )

    # Public data blob — aggregates plus ANONYMOUS per-student rows only. Names,
    # WordPress usernames, institutions, and the entire mentors list are not
    # emitted: the public dashboard doesn't render per-person detail (that lives
    # in the private dashboard). Keep only the student fields the template uses.
    public_students = [
        {
            "status": s["status"],
            "is_graduate": s["is_graduate"],
            "fieldOfStudy": s["fieldOfStudy"],
            "total_strings": s.get("total_strings", 0),
        }
        for s in students
    ]

    data_blob = {
        # The UTC date this build read Airtable, shown in the footer as
        # "Figures as of ...". Without it the page gives no way to tell a fresh
        # build from a stale one, which is how a normal week's lag got mistaken
        # for the dashboard having stopped updating. The monthly page has always
        # stated its own as-of date; this is the same courtesy.
        #
        # Date, not timestamp: the figures are a daily-grain snapshot and a
        # to-the-second time would imply a precision the numbers do not have.
        "builtAt": datetime.now(timezone.utc).strftime("%Y-%m-%d"),
        "global": global_stats,
        "translationTotals": translation_totals,
        "growth": growth,
        "instGrowth": inst_growth,
        "feedback": feedback,
        "students": public_students,
    }

    print(f"Built dashboard with {len(students)} students and {len(mentors)} mentors", file=sys.stderr)

    # Read template and inject data
    script_dir = Path(__file__).parent
    template_path = script_dir / "template.html"
    output_path = script_dir.parent / "index.html"

    if not template_path.exists():
        raise FileNotFoundError(f"Template not found: {template_path}")

    with open(template_path, "r") as f:
        template_content = f.read()

    # Replace placeholders
    inst_markers = build_inst_markers(institutions_records, countries_lookup)
    output_content = render_dashboard_page(template_content, data_blob, inst_markers)

    # Write output
    with open(output_path, "w") as f:
        f.write(output_content)

    print(f"Dashboard written to {output_path}", file=sys.stderr)

    # The same markers as the dashboard's map, on a page of their own for embedding.
    map_output_path = script_dir.parent / "map.html"
    map_template = (script_dir / "map_template.html").read_text()
    map_output_path.write_text(render_map_page(map_template, inst_markers))
    print(f"Partner map written to {map_output_path}", file=sys.stderr)
    return 0


if __name__ == "__main__":
    try:
        sys.exit(main())
    except Exception as e:
        print(f"Error: {e}", file=sys.stderr)
        sys.exit(1)
