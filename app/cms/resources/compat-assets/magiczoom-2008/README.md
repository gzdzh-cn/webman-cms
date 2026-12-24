# MagicZoom / MagicThumb 2008

The compatibility copy checks for a CSS background URL before creating an image
probe. It removes the old large image's source attribute when switching photos.
These corrections prevent hidden requests for relative paths named `none` and
`null`. The original zoom controls, loading events and copyright notices remain.

The resolver checks the path inside the theme, the original script digest and
the replacement digest. Customized scripts remain unchanged. The source bytes
for the compatibility copy are in the PHP asset build archive. The original
theme, including imported copies, stays intact.
