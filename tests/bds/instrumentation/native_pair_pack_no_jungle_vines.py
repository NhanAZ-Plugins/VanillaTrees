"""Build a disposable behavior pack for two explicitly selected native tree features."""
import json
from pathlib import Path
import shutil

HERE = Path(__file__).resolve().parent
SPECS = json.loads((HERE / 'native-feature-specs.json').read_text(encoding='utf-8'))


def write(path, data):
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_text(json.dumps(data), encoding='utf-8')


def mangrove_sequence(features, name):
    """Place a deterministic 19x3x19 soil pad before the native tree feature."""
    def scatter(key, target, x, y, z):
        write(features/(key+'.json'), {'format_version':'1.13.0','minecraft:scatter_feature':{
            'description':{'identifier':'vtseed:'+key}, 'places_feature':target,
            'iterations':1, 'x':x, 'y':y, 'z':z}})
    def sequence(key, steps):
        write(features/(key+'.json'), {'format_version':'1.13.0','minecraft:sequence_feature':{
            'description':{'identifier':'vtseed:'+key}, 'features':steps}})
    scatter('soil_east','vtseed:probe_soil',1,0,0)
    sequence('soil_row',['vtseed:probe_soil']+['vtseed:soil_east']*18)
    scatter('soil_next_row','vtseed:soil_row',-18,0,1)
    sequence('soil_layer',['vtseed:soil_row']+['vtseed:soil_next_row']*18)
    scatter('soil_next_layer','vtseed:soil_layer',-18,1,-18)
    sequence('soil_pad',['vtseed:soil_layer']+['vtseed:soil_next_layer']*2)
    scatter(name+'_pad_start','vtseed:soil_pad',-9,-3,-9)
    scatter(name+'_above','minecraft:'+SPECS[name]['feature'],-9,1,-9)
    key=name+'_sequence'
    sequence(key,['vtseed:'+name+'_pad_start','vtseed:'+name+'_above'])
    return key


def build(destination, names):
    if len(names) != 2 or any(name not in SPECS for name in names) or names[0] == names[1]:
        raise ValueError('Expected two distinct names from native-feature-specs.json')
    destination.mkdir(parents=True)
    source = HERE / 'native-tree-probe'
    shutil.copy2(source / 'manifest.json', destination / 'manifest.json')
    (destination / 'features').mkdir()
    shutil.copy2(source / 'features/probe_soil.json', destination / 'features/probe_soil.json')
    for slot, name in enumerate(names):
        features = destination / 'features'
        if name in ('mangrove','tall_mangrove'):
            sequence = mangrove_sequence(features,name)
        else:
            sequence = standard_sequence(features, name)
        parity = 'math.mod(math.floor(variable.worldx / 16), 2) * 2 + math.mod(math.floor(variable.worldz / 16), 2)'
        base, stride = (159, 16) if slot == 0 else (249, 12)
        rule_base = base+1 if name in ('mangrove','tall_mangrove') else base
        x = 8
        rule = name+'_rule'
        write(destination / 'feature_rules' / (rule+'.json'), {'format_version':'1.21.20', 'minecraft:feature_rules': {
            'description':{'identifier':'vtseed:'+rule,'places_feature':'vtseed:'+sequence},
            'conditions':{'placement_pass':'surface_pass','minecraft:biome_filter':[
                {'test':'has_biome_tag','operator':'!=','value':'the_end'}]},
            'distribution':{'iterations':1,'coordinate_eval_order':'xzy','x':x,'z':8,'y':f'{rule_base} + ({parity}) * {stride}'}}})
    # Disable only the independent jungle decoration rule in this disposable probe.
    # The native tree feature itself retains its own vine placement.
    write(destination / 'feature_rules' / 'jungle_after_surface_vines_feature.json', {
        'format_version':'1.13.0', 'minecraft:feature_rules':{
            'description':{'identifier':'minecraft:jungle_after_surface_vines_feature',
                           'places_feature':'minecraft:fixup_vines_position_feature'},
            'conditions':{'placement_pass':'after_surface_pass','minecraft:biome_filter':[
                {'test':'has_biome_tag','operator':'==','value':'vtseed_no_such_biome'}]}}})
    return [{**SPECS[name], 'name':name, 'x':8, 'z':8,
             'base':160 if i==0 else 250, 'stride':16 if i==0 else 12} for i,name in enumerate(names)]


def standard_sequence(features, name):
        soil = ['vtseed:probe_soil']
        # A 2x2 pad also supports the wide trunks. Fixed offsets do not scatter.
        # A sequence passes the previous feature's output position to the next.
        # These offsets visit (1,0), (0,1), (1,1) relative to the origin.
        for dx, dz in [(1, 0), (-1, 1), (1, 0)]:
            key = f'{name}_soil_{len(soil)}'
            write(features / (key+'.json'), {'format_version':'1.13.0', 'minecraft:scatter_feature': {
                'description':{'identifier':'vtseed:'+key}, 'places_feature':'vtseed:probe_soil',
                'iterations':1, 'x':dx, 'y':0, 'z':dz}})
            soil.append('vtseed:'+key)
        above = name+'_above'
        write(features / (above+'.json'), {'format_version':'1.13.0', 'minecraft:scatter_feature': {
            'description':{'identifier':'vtseed:'+above}, 'places_feature':'minecraft:'+SPECS[name]['feature'],
            'iterations':1, 'x':-1, 'y':1, 'z':-1}})
        sequence = name+'_sequence'
        write(features / (sequence+'.json'), {'format_version':'1.13.0', 'minecraft:sequence_feature': {
            'description':{'identifier':'vtseed:'+sequence}, 'features':soil+['vtseed:'+above]}})
        return sequence
