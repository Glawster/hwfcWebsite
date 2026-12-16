"""Static checks for the homepage's approved, locally served club photography."""

import hashlib
from html.parser import HTMLParser
from pathlib import Path
import unittest


ROOT = Path(__file__).resolve().parents[1]
PHOTO_DIGESTS = {
    "homeLadiesAction.webp": "3c9f31fa6ac23686ae0a670035e4574a57ab212f50e8b368a19dc3369a96646d",
    "homeFriendship.webp": "5b57884b6f284584bf2f78977739664de9e45cde5c0937de16ad2cfdf705efcf",
    "homeLadiesTeam.webp": "1356019e13615f4f5f912da1b1a9eb7f012fb96ddbd8cc72f6da3ff275ceddb8",
    "homeMensTeam.jpeg": "67c30f19b52c547fba5ee34300f44dfb30f73344bacea07f86886712bcfbf0ba",
    "homeClubCommunity.webp": "273aa292b3775d11a4d74dd098b7f647282f98d94a0054aa90298dff975a3158",
}


class HomePhotoParser(HTMLParser):
    """Collect photo attributes from the homepage template."""

    def __init__(self):
        super().__init__()
        self.photos = []

    def photoCollect(self, tag, attrs):
        values = dict(attrs)
        if tag == "img" and "homePhoto" in values.get("class", "").split():
            self.photos.append(values)

    # HTMLParser dispatches on this exact name, so it stays as an alias.
    handle_starttag = photoCollect


class HomepagePhotographyTest(unittest.TestCase):
    def testPhotosAreApprovedAndAccessible(self):
        parser = HomePhotoParser()
        parser.feed((ROOT / "index.php").read_text(encoding="utf-8"))
        expected = ["/assets/" + name for name in PHOTO_DIGESTS]
        self.assertEqual(expected, [photo["src"] for photo in parser.photos])

        for photo in parser.photos:
            with self.subTest(src=photo["src"]):
                path = ROOT / photo["src"].lstrip("/")
                self.assertTrue(photo["alt"].strip())
                self.assertGreater(int(photo["width"]), 0)
                self.assertGreater(int(photo["height"]), 0)
                self.assertEqual(
                    PHOTO_DIGESTS[path.name],
                    hashlib.sha256(path.read_bytes()).hexdigest(),
                )

        self.assertIn("illustrated opponents", parser.photos[0]["alt"])
        self.assertNotEqual("lazy", parser.photos[0].get("loading"))
        self.assertTrue(
            all(photo.get("loading") == "lazy" for photo in parser.photos[1:])
        )

    def testPhotographyLayoutRules(self):
        """Guard the approved image framing and responsive layout selectors."""
        homepage = (ROOT / "index.php").read_text(encoding="utf-8")
        stylesheet = (ROOT / "styles.css").read_text(encoding="utf-8")
        self.assertRegex(
            homepage,
            r'homeNewsGrid homeSocialGrid"[^>]*>\s*<div[^>]*>\s*'
            r"<p[^>]*>[^<]*</p>\s*<h2>New Over 65s",
        )
        self.assertIn('grid-template-areas: "photo heading" "photo copy";', stylesheet)
        self.assertRegex(stylesheet, r"\.homePhoto\s*\{[^}]*width: 75%;")
        self.assertRegex(
            stylesheet,
            r"\.homeTeamPhoto\s*\{[^}]*width: 100%;[^}]*height: auto;"
            r"[^}]*aspect-ratio: 4 / 3;[^}]*object-fit: cover;",
        )
        self.assertRegex(
            stylesheet, r"\.homeLadiesTeamPhoto\s*\{[^}]*object-position: center 55%;"
        )


if __name__ == "__main__":
    unittest.main()
