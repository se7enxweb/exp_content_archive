<?php /* #?ini charset="utf-8"?

# exp_content_archive: moves old content out of live sections into dated archive folders, keeping old URLs working.
# Put your own rules in settings/override/exp_content_archive.ini.append.php (or a siteaccess), not in this file.

[ArchiveSettings]
# The rules that run: each name has a block [Rule-<name>] below (in your override). Empty: nothing is archived.
RuleList[]
# RuleList[]=news

# The most nodes one run archives over every rule (0: only each rule's BatchSize). The cronjob part and the console
# command (unless --limit is given) stop there; the next run goes on.
MaxPerRun=200

# The user the cronjob part and the console command act as: it creates the dated folders and its permissions
# apply to the move workflows. A login.
RunAsUser=admin

# Each move, queued job and created folder is written to var/log/<LogFile> (empty: no log).
LogFile=content_archive.log

# Items per page on /content_archive/browse/<rule>/<year>/<month>.
BrowseLimit=20

# A rule. Copy this block into your override as [Rule-<name>] and list <name> in RuleList[].
#
# [Rule-news]
# # Shown as the heading of the archive navigation.
# Title=News archive
# # enabled: the cronjob part runs the rule; disabled: only the console command does (--rule=news).
# Cronjob=enabled
# # The subtrees to take content from (node ids). Content already inside ArchiveNodeID is never picked again.
# SourceNodeList[]
# SourceNodeList[]=61
# # The content classes to archive (class identifiers).
# ClassList[]
# ClassList[]=article
# ClassList[]=blog_post
# # The date that decides the age, per class: an ezdate or ezdatetime attribute, or published / modified (object
# # dates). A class not listed uses DefaultDateAttribute.
# DateAttributeList[]
# DateAttributeList[blog_post]=publication_date
# DefaultDateAttribute=published
# # How old content must be: a number and day(s), week(s), month(s) or year(s).
# Age=18 months
# # The node the dated folders are created below (e.g. a folder "Archive").
# ArchiveNodeID=2050
# # The dated folders: date() letters per level, separated by /. Y/m gives Archive/2024/05, Y gives Archive/2024,
# # Y/m/d gives Archive/2024/05/17. The date is the item's own (DateAttributeList), not the day of the run.
# FolderPattern=Y/m
# # The class of the dated folders and its name attribute.
# FolderClass=folder
# FolderNameAttribute=name
# # Optional: only content in one of these object states (group/state) ...
# StateFilter[]
# # StateFilter[]=content_archive/live
# # ... and only content in one of these sections (section identifiers).
# SectionFilter[]
# # SectionFilter[]=standard
# # Optional: the object state set on archived content (group/state), e.g. the group the install command creates.
# SetState=content_archive/archived
# # Optional: the section archived content (and new dated folders) get, a section identifier.
# SetSection=
# # The most nodes this rule archives in one run.
# BatchSize=50
# # enabled: only the main location of an object is archived (other locations stay where they are).
# MainNodeOnly=enabled
# # A node with content.ini [ContentJobSettings] SynchronousLimit nodes or more below it: job hands its move to the
# # kernel's background content job "move"; skip leaves it where it is (reported).
# LargeSubtree=job
# # The old URL of a moved node. history: the kernel keeps it as a history entry that redirects (301) to the new
# # URL, but gives it away when a new page with the same name is published where the old one was. alias (default):
# # it is also stored as a custom alias that redirects; a new page of that name then gets name2, the old URL stays.
# KeepOldUrl=alias

*/ ?>
