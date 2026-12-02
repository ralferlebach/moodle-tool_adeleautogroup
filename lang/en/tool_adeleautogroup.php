<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * English strings for tool_adeleautogroup.
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['activate'] = 'Activate…';
$string['activate_confirm'] = 'Activate the automation for this course now? From then on the tool adds and - where a rule says so - removes group memberships as shown in this preview. Groups are never deleted.';
$string['activate_invalidrule'] = 'Rule {$a} is not valid for this course as it is now. Edit or disable it before activating.';
$string['activate_needsconfirm'] = 'An activation needs the confirmation under the preview.';
$string['activate_norules'] = 'The automation can only be activated with at least one enabled rule.';
$string['activated'] = 'The automation is active. The first run has been queued.';
$string['active'] = 'Active';
$string['adapterunavailable'] = 'ADELE is not available in a usable version ({$a}). Nothing is changed until it is.';
$string['addfailed'] = 'The group membership could not be added.';
$string['addrule'] = 'Add rule';
$string['adeleautogroup:manage'] = 'Configure the automatic groups of a course';
$string['adeleautogroup:overview'] = 'See the site overview of automatic groups';
$string['adeleautogroup:view'] = 'See the automatic groups of a course';
$string['auditnames_none'] = 'No automatically created group carries the name of a hidden host course.';
$string['confirm_deactivate'] = 'Deactivate the automation for this course? Existing groups and memberships stay as they are.';
$string['confirm_deleterule'] = 'Delete this rule? Its groups and memberships stay; the automation no longer manages them.';
$string['confirm_resetexception'] = 'Reset this manual exception? With the next qualifying enrolment the person may be added to the group again.';
$string['confirm_reviewlegacy'] = 'Review the sources of unknown history now? A source that qualifies now carries on as usual; one that does not is dropped, and a phase left without a source ends with the next run (the remove policy of its rule applies).';
$string['count_added'] = 'Added';
$string['count_blocked'] = 'Blocked';
$string['count_created'] = 'Groups created';
$string['count_errors'] = 'Errors';
$string['count_excluded'] = 'Manual exceptions';
$string['count_removed'] = 'Removed';
$string['count_skipped'] = 'Unchanged';
$string['coursepage'] = 'ADELE – automatic groups';
$string['coursepage_intro'] = 'Puts the participants of ADELE learning paths into groups of this course. Nothing happens until the automation is activated after a preview. Groups are never deleted; memberships are only removed where a rule says so, and only when the last enrolment that carried them is gone.';
$string['deactivate'] = 'Deactivate';
$string['deactivated'] = 'The automation is off. Groups, memberships, rules and exceptions are kept.';
$string['editrule'] = 'Edit rule';
$string['error_group'] = 'Choose a group of this course.';
$string['error_grouping'] = 'Choose a grouping of this course.';
$string['error_grouptaken'] = 'This group is already the target of another rule dimension.';
$string['error_host'] = 'This course is not a host course of a learning path here.';
$string['error_hostinhostrole'] = 'A host course cannot be chosen in the host role.';
$string['error_mode'] = 'This mode is not available for this role.';
$string['error_nopredicate'] = 'Choose a learning path or a host course.';
$string['error_pair'] = 'This learning path is not embedded in this host course.';
$string['error_path'] = 'This learning path does not concern this course in this role.';
$string['error_policyconflict'] = 'Another rule for the same group ({$a}) says otherwise about removing. Rules sharing a group must agree.';
$string['error_role'] = 'This role is not switched on for this course.';
$string['event_course_activated'] = 'Automatic groups activated';
$string['event_course_deactivated'] = 'Automatic groups deactivated';
$string['event_exception_reset'] = 'Manual group exception reset';
$string['event_rule_created'] = 'Automatic group rule created';
$string['event_rule_deleted'] = 'Automatic group rule deleted';
$string['event_rule_updated'] = 'Automatic group rule updated';
$string['exceptionreset'] = 'The exception has been reset.';
$string['exceptions'] = 'Manual exceptions';
$string['exceptions_intro'] = 'These people were taken out of a group by hand. The tool does not add them again while the enrolment that carried them lasts. Resetting an exception lets the tool add the person again.';
$string['filter_all'] = 'All';
$string['groupingmode_existing'] = 'Existing grouping';
$string['groupingmode_new'] = 'New grouping';
$string['groupingmode_none'] = 'No grouping';
$string['groupingname_per_host'] = 'ADELE – host courses';
$string['groupingname_per_path'] = 'ADELE – learning paths';
$string['groupingname_per_path_host'] = 'ADELE – learning paths by host course';
$string['holdmaxdays'] = 'Privacy holds kept at most (days)';
$string['holdmaxdays_desc'] = 'After a privacy deletion the automation leaves the person alone in the course while the ADELE enrolments of that time exist, but no longer than this. 0: no limit.';
$string['hostcourses'] = 'Host courses';
$string['hostname_hidden'] = '#{$a}';
$string['hostrole_off'] = 'Switch host role off';
$string['hostrole_on'] = 'Switch host role on';
$string['inactive'] = 'Inactive';
$string['invalidaction'] = 'Unknown action.';
$string['label_hiddenhost'] = 'Hidden course (id: {$a})';
$string['label_host'] = '{$a->name} (id: {$a->id})';
$string['label_path'] = '{$a->name} (id: {$a->id})';
$string['label_target_group'] = 'Chosen group';
$string['lastrun'] = 'Last run';
$string['learningpath'] = 'Learning path';
$string['ledgerretention'] = 'Ended records kept (days)';
$string['ledgerretention_desc'] = 'Records of ended memberships older than this are deleted by the sweep, with their sources. 0 keeps them.';
$string['legacy_notice'] = '{$a} membership phase(s) are carried by sources stored before version 2026120101. Whether these sources ever qualified is not known; they are kept until you review them.';
$string['legacyreviewed'] = 'Sources reviewed: {$a->kept} kept, {$a->dropped} dropped. A run has been queued.';
$string['locktimeout'] = 'The course is being reconciled right now. Please try again in a moment.';
$string['maxchanges'] = 'Changes per run';
$string['maxchanges_desc'] = 'A run stops after this many group changes and continues in a follow-up task.';
$string['members_excluded'] = 'Exceptions';
$string['members_foreign'] = 'Added by hand';
$string['members_managed'] = 'Managed';
$string['missinggroup'] = '(group deleted)';
$string['mode_existing'] = 'Existing group';
$string['mode_per_host'] = 'One group per host course';
$string['mode_per_path'] = 'One group per learning path';
$string['mode_per_path_host'] = 'One group per learning path and host course';
$string['needsconfirm'] = 'This action needs an explicit confirmation.';
$string['norules'] = 'No rules yet.';
$string['nostructure'] = 'No learning path concerns this course in the roles switched on.';
$string['notactive'] = 'The automation of this course is not active.';
$string['overview'] = 'ADELE AutoGroup overview';
$string['overview_intro'] = 'Courses that have a configuration for automatic groups. Counts only.';
$string['overview_none'] = 'No course uses automatic groups yet.';
$string['pattern_desc'] = 'Placeholders: {lpname}, {lpid}, {coursename}, {courseid}. Only used when a group is created; renaming a group later is kept.';
$string['pattern_host'] = 'Name of a group per host course';
$string['pattern_host_default'] = 'Course {coursename} (id: {courseid})';
$string['pattern_path'] = 'Name of a group per learning path';
$string['pattern_path_default'] = 'Learning path {lpname} (id: {lpid})';
$string['pattern_pathhost'] = 'Name of a group per learning path and host course';
$string['pattern_pathhost_default'] = 'Learning path {lpname} (id: {lpid}) – course {coursename} (id: {courseid})';
$string['pluginname'] = 'ADELE AutoGroup';
$string['postonly'] = 'This action can only be carried out with a form (POST).';
$string['preview'] = 'Preview';
$string['preview_intro'] = 'What a run would do now. Nothing has been changed.';
$string['preview_nothing'] = 'A run would change no membership.';
$string['previewstale'] = 'The configuration changed since the preview was shown. Check the new preview and confirm again.';
$string['previewstate_conflict'] = 'Blocked: a group with this name exists';
$string['previewstate_grouping'] = 'Blocked: grouping deleted';
$string['previewstate_missing'] = 'Blocked: group missing';
$string['previewstate_new'] = 'Would be created or linked';
$string['previewstate_ok'] = 'Exists';
$string['previewstate_policy'] = 'Blocked: rules disagree about removing';
$string['privacy:metadata:core_group'] = 'The tool adds people to groups and removes them, marked as its own memberships.';
$string['privacy:metadata:course'] = 'The configuration of a course.';
$string['privacy:metadata:hold'] = 'People whose records were deleted while they kept an ADELE enrolment in the course; the tool leaves their group memberships there alone.';
$string['privacy:metadata:hold:courseid'] = 'The course.';
$string['privacy:metadata:hold:timecreated'] = 'When the records were deleted.';
$string['privacy:metadata:hold:ueids'] = 'The ADELE enrolments of the person in the course when the hold was made; the hold ends when none of them exists any more.';
$string['privacy:metadata:hold:userid'] = 'The person.';
$string['privacy:metadata:member'] = 'The group memberships the tool manages for a person, and manual exceptions.';
$string['privacy:metadata:member:courseid'] = 'The course.';
$string['privacy:metadata:member:groupid'] = 'The group.';
$string['privacy:metadata:member:phase'] = 'How often the membership started anew.';
$string['privacy:metadata:member:status'] = 'Managed, added by hand, manual exception or ended.';
$string['privacy:metadata:member:timecreated'] = 'When the record was created.';
$string['privacy:metadata:member:timemodified'] = 'When the record was last changed.';
$string['privacy:metadata:member:userid'] = 'The person.';
$string['privacy:metadata:rule'] = 'A rule of a course.';
$string['privacy:metadata:source'] = 'The enrolments that carry a managed membership.';
$string['privacy:metadata:source:hostid'] = 'The host course.';
$string['privacy:metadata:source:hostueid'] = 'The enrolment in the host course.';
$string['privacy:metadata:source:lpid'] = 'The learning path.';
$string['privacy:metadata:source:memberid'] = 'The membership record.';
$string['privacy:metadata:source:ueid'] = 'The ADELE enrolment.';
$string['privacy:metadata:timemodified'] = 'When it was last changed.';
$string['privacy:metadata:usermodified'] = 'Who changed it last.';
$string['queued'] = 'A run has been queued.';
$string['removefailed'] = 'The group membership could not be removed.';
$string['repair'] = 'Repair';
$string['repair_confirm'] = 'Confirmation';
$string['repair_confirm_label'] = 'I want to repair this target. The group linked or created takes the place of the missing one.';
$string['repair_groupingmissing'] = 'The grouping of the rule no longer exists. Edit the rule (choose a grouping or none) before creating a new group.';
$string['repair_intro_conflict'] = 'The name of the new group is already used by another group of this course. Link that group (or another one) or create a group with a different name.';
$string['repair_intro_missing'] = 'The group of this target was deleted. Link an existing group or create a new one.';
$string['repair_intro_ok'] = 'This target is fine.';
$string['repair_newgroupname'] = 'New group';
$string['repair_notneeded'] = 'This target does not need a repair.';
$string['repairmode'] = 'Repair by';
$string['repairmode_create'] = 'Creating a new group';
$string['repairmode_link'] = 'Linking an existing group';
$string['resetexception'] = 'Reset exception';
$string['reviewlegacy'] = 'Review sources of unknown history…';
$string['role'] = 'Role';
$string['role_host'] = 'Host course';
$string['role_target'] = 'Target course';
$string['roles'] = 'Roles of this course';
$string['rule_enabled'] = 'Enabled';
$string['rule_enabled_label'] = 'Apply this rule';
$string['rule_group'] = 'Group';
$string['rule_grouping'] = 'Grouping';
$string['rule_groupingmissing'] = 'Grouping deleted';
$string['rule_groupingmode'] = 'Grouping';
$string['rule_groupingmode_help'] = 'New groups can be put into a grouping: an existing one, or a new one created when the rule is saved.';
$string['rule_groupingname'] = 'Name of the new grouping';
$string['rule_hostfilter'] = 'Only these host courses';
$string['rule_hostid'] = 'Host course';
$string['rule_lpfilter'] = 'Only these learning paths';
$string['rule_lpfilter_help'] = 'Leave empty for all learning paths (and host courses) of this course.';
$string['rule_lpid'] = 'Learning path';
$string['rule_mode'] = 'Mode';
$string['rule_mode_help'] = 'Existing group: everyone who qualifies goes into one chosen group. The other modes create one group per learning path, per host course, or per pair.';
$string['rule_removepolicy'] = 'Remove';
$string['rule_removepolicy_help'] = 'Off (default): memberships stay when the enrolment ends. On: the tool removes its own membership when the last enrolment that carried it has been deleted. Suspension or expiry never removes; memberships added by hand are never removed.';
$string['rule_removepolicy_label'] = 'Remove the membership after the final unenrolment';
$string['rule_role'] = 'Role';
$string['rule_role_help'] = 'Target course: people enrolled by ADELE because this course is a node of a learning path. Host course: people enrolled by ADELE into this course because a learning path is embedded here.';
$string['rule_scope'] = 'Scope';
$string['rules'] = 'Rules';
$string['rulesaved'] = 'The rule has been saved.';
$string['run_origin'] = 'Started by';
$string['runnow'] = 'Run now';
$string['runretention'] = 'Runs kept per course';
$string['runretention_desc'] = 'How many runs are kept in the log of a course.';
$string['runs'] = 'Last runs';
$string['settings'] = 'Settings';
$string['settings_names'] = 'Names of new groups';
$string['settings_names_desc'] = 'Patterns for the names of groups the tool creates.';
$string['settings_operation'] = 'Operation';
$string['since'] = 'Since';
$string['status'] = 'Status';
$string['status_active'] = 'Active since {$a}';
$string['status_inactive'] = 'Not active. Nothing is changed automatically.';
$string['structure'] = 'Learning paths of this course';
$string['sweepbudget'] = 'Time budget of the sweep (seconds)';
$string['sweepbudget_desc'] = 'The scheduled sweep stops after this time and continues with the next course on its next run.';
$string['target'] = 'Target';
$string['targetrole_off'] = 'Switch target role off';
$string['targetrole_on'] = 'Switch target role on';
$string['targets'] = 'Target groups';
$string['targetstatus'] = 'State';
$string['targetstatus_conflict'] = 'Name taken';
$string['targetstatus_missing'] = 'Group missing';
$string['targetstatus_ok'] = 'OK';
$string['task_reconcile_course'] = 'Reconcile the automatic groups of a course';
$string['task_sweep'] = 'Reconcile automatic groups (sweep)';
$string['unclear_notice'] = '{$a} membership(s) carry the marker of this tool, but at the upgrade it could not be proven that this installation added them (added in the same second as the installation and the record). They are treated as memberships of their own and are never removed by the automation. If they should go, remove them on Moodle\'s group page.';
$string['unknownpath'] = 'Unknown learning path';
