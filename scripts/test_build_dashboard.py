"""Tests for the dashboard build. Run from the repository root:

    python3 -m unittest discover -s scripts -p 'test_*.py' -v

The build imports requests at the top for its Airtable and WordPress.org calls; none of
the code under test makes a request, so a stub stands in for it when it is not installed.
"""

import sys
import types
import unittest
from pathlib import Path

SCRIPTS = Path(__file__).parent
sys.modules.setdefault("requests", types.ModuleType("requests"))
sys.path.insert(0, str(SCRIPTS))

import build_dashboard  # noqa: E402

NEW_CITIES = {
    ("managua", "Nicaragua"): "Managua",
    ("serang", "Indonesia"): "Serang",
    ("purwokerto", "Indonesia"): "Purwokerto",
    ("trento", "Italy"): "Trento",
    ("roma", "Italy"): "Rome",
    ("ferrara", "Italy"): "Ferrara",
    ("bari", "Italy"): "Bari",
    ("valencia", "Spain"): "Valencia",
}


class PartnerMapTest(unittest.TestCase):
    def test_new_cities_have_coordinates(self):
        for key, display in NEW_CITIES.items():
            lat, lng, shown = build_dashboard.CITY_COORDS[key]
            self.assertEqual(shown, display)
            self.assertTrue(-90 <= lat <= 90 and -180 <= lng <= 180)

    def test_uppercase_airtable_city_gets_a_pin(self):
        # Airtable stores "PURWOKERTO"; the lookup lowercases it.
        f = build_dashboard.FIELDS["institutions"]
        rec = {"id": "rec1", "fields": {f["name"]: "Universitas Muhammadiyah Purwokerto",
               f["current_stage"]: {"name": "Confirmed"}, f["country"]: ["recID"],
               f["city"]: "PURWOKERTO", f["website"]: "ump.ac.id"}}
        pins = build_dashboard.build_inst_markers([rec], {"recID": {"name": "Indonesia"}})
        self.assertEqual(pins[0]["city"], "Purwokerto")
        self.assertEqual(pins[0]["institutions"][0]["url"], "https://ump.ac.id")


class MapPageTest(unittest.TestCase):
    def test_render_map_page_injects_markers(self):
        out = build_dashboard.render_map_page("const INST_MARKERS = /*INST_MARKERS*/;", [{"city": "Pisa"}])
        self.assertIn('const INST_MARKERS = [{"city":"Pisa"}];', out)
        self.assertNotIn("/*INST_MARKERS*/", out)

    def test_render_map_page_cannot_close_the_script(self):
        out = build_dashboard.render_map_page("/*INST_MARKERS*/", [{"city": "</script><b>x"}])
        self.assertNotIn("</script>", out)
        self.assertIn("<\\/script>", out)

    def test_map_template_has_the_placeholder_and_shared_script(self):
        text = (SCRIPTS / "map_template.html").read_text()
        self.assertIn("/*INST_MARKERS*/", text)
        self.assertIn('src="assets/partner-map.js"', text)
        self.assertIn('content="noindex"', text)

    def test_map_template_opens_links_outside_the_frame(self):
        # Framed on wordpress.org: a link that loaded inside the frame (OpenStreetMap's
        # copyright page refuses to be framed) would leave the visitor without the map.
        text = (SCRIPTS / "map_template.html").read_text()
        self.assertIn('<base target="_blank">', text)

    def test_map_template_pins_every_cdn_file(self):
        # map.html is framed on wordpress.org: each file from the CDN carries its hash.
        text = (SCRIPTS / "map_template.html").read_text()
        cdn_tags = [t for t in text.split("<") if "cdnjs.cloudflare.com" in t]
        self.assertEqual(len(cdn_tags), 5)
        for tag in cdn_tags:
            self.assertIn('integrity="sha512-', tag)
            self.assertIn('crossorigin="anonymous"', tag)


class DashboardPageTest(unittest.TestCase):
    def test_render_dashboard_page_injects_data_and_markers(self):
        out = build_dashboard.render_dashboard_page(
            "const D = /*DATA_BLOB*/; const M = /*INST_MARKERS*/;", {"builtAt": "x"}, [{"city": "Pisa"}])
        self.assertEqual(out, 'const D = {"builtAt":"x"}; const M = [{"city":"Pisa"}];')

    def test_render_dashboard_page_cannot_close_the_script(self):
        out = build_dashboard.render_dashboard_page(
            "/*DATA_BLOB*/ /*INST_MARKERS*/",
            {"fieldOfStudy": {"</script><b>x": 1}}, [{"city": "</script><b>y"}])
        self.assertNotIn("</script>", out)
        self.assertEqual(out.count("<\\/script>"), 2)


class JoinedStudentsTest(unittest.TestCase):
    """The card and the growth chart must count the same students."""

    def test_every_track_and_outcome_counts_as_joined(self):
        k = build_dashboard.status_key
        for status in build_dashboard.PARTICIPANT_STATUSES | {
            build_dashboard.GRADUATE_STATUS, "Dropped out", "Paused", "Fail",
            "A Track Added Tomorrow",
        }:
            self.assertTrue(build_dashboard.has_joined(k(status)), status)

    def test_never_started_does_not_count(self):
        k = build_dashboard.status_key
        for status in ["Interested", "Not moving forward", "SPAM", " spam ", "", None]:
            self.assertFalse(build_dashboard.has_joined(k(status)), repr(status))

    def test_growth_chart_has_no_status_allowlist(self):
        # The chart once kept its own list of "joined" statuses and missed every
        # track added later (893 on the chart against 1034 on the card).
        src = (SCRIPTS / "build_dashboard.py").read_text()
        self.assertNotIn("JOINED_STATUS_KEYS", src)
        self.assertIn("if not has_joined(status_n):", src)

    def test_card_reads_the_build_figure(self):
        text = (SCRIPTS / "template.html").read_text()
        self.assertIn("started = g.studentsJoined", text)


if __name__ == "__main__":
    unittest.main()
