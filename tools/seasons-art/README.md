# The pictures of the Christmas calendar

Draws the doors, gifts and badges in `extensions/Others/PaywarrSeasons/lights`. Only needed to change a picture; nothing here
runs in a shop, in CI or in the image.

Needs Python 3.11 with `bpy` 5.0.1 and `pillow`, and `hdr/studio_small_09.hdr` (Poly Haven, CC0) beside the scripts.

```
mkdir -p d
python doors.py all 72                          # all 24 doors; or 3,17 for some
ORTHO=5.66 CY=.23 python doors.py 22,24 80      # the two tall ones need more room
python doors.py extra 90 && python doors.py chain 48
python webp.py                                  # writes the finished pictures
```
