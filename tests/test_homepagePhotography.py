"""Static checks for the homepage's original, locally served club photography."""
import hashlib
from html.parser import HTMLParser
from pathlib import Path
import unittest


ROOT = Path(__file__).resolve().parents[1]
PHOTO_DIGESTS = {
    "homeLadiesAction.webp": "736d217228333646fb688e1e1c57fbfd16093d9f48510f5d776009ed5a0ffe8a",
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

    def handle_starttag(self, tag, attrs):
        values = dict(attrs)
        if tag == "img" and "homePhoto" in values.get("class", "").split():
            self.photos.append(values)


class HomepagePhotographyTest(unittest.TestCase):
    def testPhotosAreOriginalAndAccessible(self):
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

        self.assertNotEqual("lazy", parser.photos[0].get("loading"))
        self.assertTrue(
            all(photo.get("loading") == "lazy" for photo in parser.photos[1:])
        )


if __name__ == "__main__":
    unittest.main()
