# Changelog

Release notes for this Moodle line, newest first. The release workflow publishes the
first `## ` section to the Moodle Marketplace, so every version bump PR adds one on top:
`## <release> (<version>)`, with both values copied from version.php.

Write for a Moodle admin deciding whether to upgrade: what changed, and whether anything
needs doing. Keep each bullet on one line, because the Marketplace turns every newline into a
line break, and leave out AB# ticket numbers. Example, indented so the workflow ignores it
(write yours without the indent):

    ## X.Y.Z (YYYYMMDDXX)

    ### Fixed
    - Ally feedback icons on images inside tables sit next to the image again.

    ### Changed
    - <one line on behaviour an admin or teacher will notice>

    ### Upgrade notes
    - No database changes and no new settings.

## 5.2.4 (2026110201)

### Added
- Ally's configuration link and the institution and course reports can launch over LTI 1.3. Each one uses LTI 1.3 once its Ally tool is registered in Moodle (Add LTI Advantage) and active; until then it launches over LTI 1.1 with the key and secret, as before.
- A new LTI 1.3 section in the Ally settings lists the registration URL for each Ally tool and whether it is registered.

### Upgrade notes
- No database changes and no new settings. LTI 1.3 is optional: nothing changes until an admin registers the Ally tools.

## 5.2.3 (2026110200)

### Fixed
- Fixed an issue in the Instructor Feedback where removing a GIF that could cause seizures removed only its accessibility score. The GIF is now also removed from the course content, so students no longer see it.

### Upgrade notes
- No database changes and no new settings.
