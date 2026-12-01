# Security Policy

## Supported versions

Venusian is pre-1.0. No 0.x release receives security fixes or advisories; fixes land in the
next release line. Security support starts with 1.0.

| Version | Security fixes |
|---------|----------------|
| < 1.0   | No             |

## Reporting a vulnerability

Please don't open a public issue for a security problem.

Report it privately through GitHub: the **Report a vulnerability** button on this repository's
**Security** tab. If that isn't available, email **info@projectsaturnstudios.com**.

Include what you found, the affected version, and steps to reproduce. Reports are read and
weighed for the release line in development; before 1.0 there is no response-time commitment.

## Security model

- Pixels and paths are handled by PlutoVG, in C, through ext-plutovg. This package parses nothing.
- A path goes to PlutoVG from the memory its outline gives, read by ext-plutovg at the outline's addresses.
- Memory a surface lends is drawn into only when its format equals `FormatSpec::bgra8Premultiplied()` at the surface's size, with rows at a stride of whole pixels no shorter than the width, at a 4-byte aligned address; any other is refused before PlutoVG is handed it. The address itself is trusted, and the `PixelMemory`, with its owner, is kept for the frame's life.
- A frame gives `PixelMemory` with the address of its pixels; a caller holding it can write anywhere in the frame.
