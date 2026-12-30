# Generated raster fixtures

These small test images were generated procedurally for this project: solid RGB
(32,120,160),24x16 pixels. PNG/JPEG/WebP use Pillow; HEIC was encoded from that PNG
with libheif/x265 in a disposable development container. No external photograph
or company/customer media is included. oriented.jpg adds test-only orientation6
and an Artist marker. large.png is a solid2000x1000 sizing fixture. Tests preserve
original bytes and verify actual native HEIC/JPEG/PNG/WebP decoding, private WebP
output, orientation and removal of display metadata.
