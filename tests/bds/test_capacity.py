"""Small exhaustive checks for the finite-sample capacity diagnostic."""
import itertools
import runpy
import unittest
from pathlib import Path


D = runpy.run_path(str(Path(__file__).with_name("diagnose-capacity.py")))
METRIC = D["METRIC"]
SCALE = D["SCALE"]


class CapacityTest(unittest.TestCase):
    def test_rotated_coordinates_and_axes(self):
        first = [(0, 0, 0, "l", "x"), (1, 1, 0, "a", "_"), (0, 2, 0, "v", "2")]
        rotated = [(1, 0, 0, "l", "z"), (1, 1, 1, "b", "_"), (1, 2, 0, "v", "2")]
        other = rotated[:-1] + [(1, 2, 0, "v", "8")]
        ids = {}
        turns = [D["encode"](s, 2, ids) for s in [first, rotated, other]]
        self.assertEqual(min(turns[0]), min(turns[1]))
        self.assertNotEqual(min(turns[0]), min(turns[2]))
        self.assertEqual(D["distances"](turns)[0], [0, SCALE // 2])
        expected = METRIC["summarize"]([
            METRIC["nearest"](METRIC["transform"](s, 2, 0, "geometry"),
                              [METRIC["transform"](first, 2, t, "geometry") for t in range(8)])
            for s in [first, rotated, other]
        ])
        D["check_score"](turns, turns[:1], expected)
        with self.assertRaises(ValueError):
            D["check_score"](turns, turns[:1], dict(expected, exact=0))

    def test_all_nonempty_subsets_as_candidates(self):
        # The optimum may use candidates absent from the target collection.
        choices = range(1, 8)
        for masks in itertools.combinations_with_replacement(choices, 4):
            targets = [(mask,) for mask in masks]
            rows = D["distances"](targets)
            for k in (1, 2, 3, 4):
                upper, _ = D["bound"](rows, k)
                best = max(
                    sum(max((a & b).bit_count() / (a | b).bit_count() for b in pool)
                        for a in masks) / len(masks)
                    for pool in itertools.combinations(choices, k)
                )
                self.assertGreaterEqual(upper + 1e-12, best, (masks, k))
                self.assertLessEqual(upper, 1)
                if k >= len(set(masks)):
                    self.assertEqual(upper, 1.0)

    def test_separated_targets_and_shared_pool(self):
        rows = D["distances"]([(1,), (2,), (4,), (8,)])
        self.assertLess(D["bound"](rows, 2)[0], 0.7)
        self.assertEqual(D["bound"](rows, 4)[0], 1.0)
        with self.assertRaises(ValueError):
            D["bound"](rows, 0)


if __name__ == "__main__":
    unittest.main()
