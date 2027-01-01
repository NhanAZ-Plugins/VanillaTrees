"""Use BDS native selector features inside the disposable seeded feature probe."""
import json
from native_pair_pack import build

SELECTORS={
    'oak':'random_oak_tree_from_sapling_feature',
    'spruce':'select_standing_spruce_tree_feature',
    'jungle':'select_undecorated_jungle_tree_feature',
    'dark_oak':'select_roofed_tree_feature',
    'mangrove':'random_mangrove_tree_feature',
    'poplar':'select_poplar_tree_feature',
}


def build_selectors(destination,names):
    if any(name not in SELECTORS for name in names):
        raise ValueError('Unsupported native selector')
    specs=build(destination,names)
    for spec in specs:
        name=spec['name']; path=destination/'features'/(name+'_above.json')
        feature=json.loads(path.read_text(encoding='utf-8'))
        feature['minecraft:scatter_feature']['places_feature']='minecraft:'+SELECTORS[name]
        path.write_text(json.dumps(feature),encoding='utf-8')
        spec['selector']=SELECTORS[name]
        if name in ('oak','spruce'):
            spec['blocks']={**spec['blocks'],'vine':'v'}
        if name=='poplar':
            spec['blocks']={**spec['blocks'],'orange_poplar_leaves':'o','yellow_poplar_leaves':'y'}
            spec['blocks'].pop('red_poplar_leaves',None)
            spec['blocks']['red_poplar_leaves']='c'
    return specs
