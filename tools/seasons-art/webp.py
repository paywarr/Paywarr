import os,sys
from PIL import Image
D=os.path.dirname(os.path.abspath(__file__))+'/../../extensions/Others/PaywarrSeasons/lights/'; src=os.path.dirname(os.path.abspath(__file__))+'/d/'
for d in (map(int,sys.argv[1].split(',')) if len(sys.argv)>1 else range(1,25)):
    for k in('frame','leaf'):
        p=f'{src}{d}-{k}.png'
        if not os.path.exists(p): print('missing',d,k); continue
        im=Image.open(p).convert('RGBA'); im.save(f'{D}{k}-{d}.webp',quality=82,method=6)
        im.resize((360,450),Image.LANCZOS).save(f'{D}s-{k}-{d}.webp',quality=80,method=6)
for n in('gift-sun','gift-gift','gift-tag','gift-key','gift-bird','gift-candle','gift-star','rank-common','rank-uncommon','rank-rare','rank-epic','rank-legendary'):
    Image.open(f'{src}{n}.png').convert('RGBA').save(f'{D}{n}.webp',quality=84,method=6)
Image.open(src+'chain.png').convert('RGBA').resize((480,600),Image.LANCZOS).save(D+'chain.webp',quality=80,method=6)
