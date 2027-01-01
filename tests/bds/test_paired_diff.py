import unittest

from paired_diff import compare


class PairedDiffTest(unittest.TestCase):
    def test_same_geometry_merges_leaf_colors(self):
        a=[(0,0,0,'l','y'),(1,2,0,'a','_')]
        b=[(0,0,0,'l','y'),(1,2,0,'b','_')]
        result=compare(a,b,(10,100,-20))
        self.assertEqual(result['jaccard'],1)
        self.assertIsNone(result['first_difference'])

    def test_first_difference_uses_world_coordinates_and_axes(self):
        result=compare([(0,0,0,'l','y')],[(0,0,0,'l','x')],(10,100,-20))
        self.assertEqual(result['jaccard'],0)
        self.assertEqual(result['first_difference']['position'],[10,100,-20])

    def test_missing_block_and_duplicates(self):
        a=[(0,0,0,'l','y'),(1,1,0,'f','_')]
        result=compare(a,a[:1],(0,0,0))
        self.assertEqual(result['jaccard'],.5)
        self.assertEqual(result['categories']['leaves'],0)
        with self.assertRaises(ValueError): compare(a,a+a,(0,0,0))


if __name__=='__main__': unittest.main()
