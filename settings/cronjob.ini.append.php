<?php /* #?ini charset="utf-8"?

[CronjobSettings]
ExtensionDirectories[]=exp_content_archive
# Once a night: archiving is not urgent, and a quiet hour keeps the moves away from editors.
CrontabSchedule_contentarchive=17 3 * * *

# The part contentarchive: runs the rules of exp_content_archive.ini (Cronjob=enabled), MaxPerRun nodes at most.
#   php runcronjobs.php contentarchive
[CronjobPart-contentarchive]
Scripts[]
Scripts[]=contentarchive.php

[CrontabSettings]
Parts[]=contentarchive

*/ ?>
