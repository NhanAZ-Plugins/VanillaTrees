import unittest

from shape_codec import decode


class ShapeCodecTest(unittest.TestCase):
    def test_single_and_multiple_vine_faces(self):
        # 9aps is a base-36 coordinate. Its value must survive either suffix.
        single = list(decode("9apsv1"))[0]
        multiple = list(decode("9apsv10"))[0]
        self.assertEqual(single[:3], multiple[:3])
        self.assertEqual(single[3:], ("v", "1"))
        self.assertEqual(multiple[3:], ("v", "10"))

    def test_other_block_kinds(self):
        self.assertEqual(list(decode("0ly")), [(-18, -8, -18, "l", "y")])


if __name__ == "__main__":
    unittest.main()
