-- ADELE AutoGroup 2026112800: lesender Kurs-Snapshot.
-- Platzhalter __P__ und __C__ ausschließlich über AG_snapshot.sh ersetzen.
-- Keine Namen/Passwörter; IDs und Namenshashes sind dennoch pseudonyme Daten.
SELECT 'VERSION', plugin, value FROM __P__config_plugins
 WHERE name = 'version' AND plugin IN ('tool_adeleautogroup','local_adele','mod_adele','enrol_adele') ORDER BY plugin;
SELECT 'COURSE', id, groupmode, groupmodeforce, defaultgroupingid FROM __P__course WHERE id = __C__;
SELECT 'ACTIVITY', id, groupmode, groupingid, MD5(COALESCE(availability,'')) FROM __P__course_modules WHERE course = __C__ ORDER BY id;
SELECT 'CONFIG', courseid, enabled, targetrole, hostrole, revision, timeenabled FROM __P__tool_adeleautogroup_course WHERE courseid = __C__;
SELECT 'RULE', id, role, mode, groupid, lpid, hostid, groupingmode, groupingid, removepolicy, enabled FROM __P__tool_adeleautogroup_rule WHERE courseid = __C__ ORDER BY id;
SELECT 'FILTER', f.ruleid, f.kind, f.itemid FROM __P__tool_adeleautogroup_filter f JOIN __P__tool_adeleautogroup_rule r ON r.id = f.ruleid WHERE r.courseid = __C__ ORDER BY f.ruleid, f.kind, f.itemid;
SELECT 'TARGET', id, mapkey, groupid, groupingid, origin, status, lpid, hostid FROM __P__tool_adeleautogroup_target WHERE courseid = __C__ ORDER BY id;
SELECT 'ROUTE', lpid, hostid, role FROM __P__tool_adeleautogroup_struct WHERE courseid = __C__ ORDER BY lpid, hostid, role;
SELECT 'GROUP', id, MD5(name), enablemessaging FROM __P__groups WHERE courseid = __C__ ORDER BY id;
SELECT 'GROUPING', id, MD5(name) FROM __P__groupings WHERE courseid = __C__ ORDER BY id;
SELECT 'GROUPING_LINK', gg.groupingid, gg.groupid FROM __P__groupings_groups gg JOIN __P__groupings gp ON gp.id = gg.groupingid WHERE gp.courseid = __C__ ORDER BY gg.groupingid, gg.groupid;
SELECT 'CORE_MEMBER', gm.id, gm.groupid, gm.userid, gm.component, gm.itemid FROM __P__groups_members gm JOIN __P__groups g ON g.id = gm.groupid WHERE g.courseid = __C__ ORDER BY gm.groupid, gm.userid, gm.id;
SELECT 'LEDGER', id, targetid, groupid, userid, status, phase FROM __P__tool_adeleautogroup_member WHERE courseid = __C__ ORDER BY targetid, userid, id;
SELECT 'SOURCE', s.memberid, s.ueid, s.hostueid, s.lpid, s.hostid,
       CASE WHEN ue.id IS NULL THEN 0 ELSE 1 END,
       COALESCE(ue.status,-1), COALESCE(ue.timestart,0), COALESCE(ue.timeend,0), COALESCE(e.status,-1),
       CASE WHEN s.hostueid = 0 THEN -1 WHEN hu.id IS NULL THEN 0 ELSE 1 END,
       COALESCE(hu.status,-1), COALESCE(hu.timestart,0), COALESCE(hu.timeend,0), COALESCE(he.status,-1)
 FROM __P__tool_adeleautogroup_source s JOIN __P__tool_adeleautogroup_member m ON m.id = s.memberid
 LEFT JOIN __P__user_enrolments ue ON ue.id = s.ueid LEFT JOIN __P__enrol e ON e.id = ue.enrolid
 LEFT JOIN __P__user_enrolments hu ON hu.id = s.hostueid LEFT JOIN __P__enrol he ON he.id = hu.enrolid
 WHERE m.courseid = __C__ ORDER BY s.memberid, s.ueid, s.hostueid;
SELECT 'ENROLMENT', e.courseid, e.id, e.enrol, e.customint1, e.customint2, e.status,
       ue.id, ue.userid, ue.status, ue.timestart, ue.timeend
 FROM __P__enrol e JOIN __P__user_enrolments ue ON ue.enrolid = e.id
 WHERE e.courseid = __C__ OR e.courseid IN (SELECT hostid FROM __P__tool_adeleautogroup_struct WHERE courseid = __C__ AND hostid > 0)
 OR e.courseid IN (SELECT hostid FROM __P__tool_adeleautogroup_rule WHERE courseid = __C__ AND hostid > 0)
 OR e.courseid IN (SELECT s.hostid FROM __P__tool_adeleautogroup_source s JOIN __P__tool_adeleautogroup_member m ON m.id = s.memberid WHERE m.courseid = __C__ AND s.hostid > 0)
 ORDER BY e.courseid, e.id, ue.userid, ue.id;
-- Diagnose: ein Treffer ist ein Befund zur Einzelfallprüfung, nicht automatisch ein Fehler.
SELECT 'DUP_TARGET_GROUP', groupid, COUNT(*) FROM __P__tool_adeleautogroup_target WHERE courseid = __C__ AND groupid > 0 AND status = 'ok' GROUP BY groupid HAVING COUNT(*) > 1 ORDER BY groupid;
SELECT 'MISSING_GROUPING', r.id, r.groupingid FROM __P__tool_adeleautogroup_rule r LEFT JOIN __P__groupings gp ON gp.id = r.groupingid AND gp.courseid = r.courseid WHERE r.courseid = __C__ AND r.groupingid > 0 AND gp.id IS NULL ORDER BY r.id;
SELECT 'MARKER_WITHOUT_LEDGER', gm.id, gm.groupid, gm.userid, gm.itemid FROM __P__groups_members gm JOIN __P__groups g ON g.id = gm.groupid LEFT JOIN __P__tool_adeleautogroup_member m ON m.id = gm.itemid AND m.groupid = gm.groupid AND m.userid = gm.userid AND m.courseid = g.courseid WHERE g.courseid = __C__ AND gm.component = 'tool_adeleautogroup' AND m.id IS NULL ORDER BY gm.id;
SELECT 'MANAGED_WITHOUT_OWN_MARKER', m.id, m.groupid, m.userid FROM __P__tool_adeleautogroup_member m LEFT JOIN __P__groups_members gm ON gm.groupid = m.groupid AND gm.userid = m.userid AND gm.component = 'tool_adeleautogroup' AND gm.itemid = m.id WHERE m.courseid = __C__ AND m.status = 'managed' AND gm.id IS NULL ORDER BY m.id;
-- Heuristik: voller Name eines verborgenen Hosts im Zielgruppennamen; keine Namen ausgeben.
SELECT 'HIDDEN_HOST_NAME_MATCH', t.id, t.groupid, t.hostid FROM __P__tool_adeleautogroup_target t JOIN __P__groups g ON g.id = t.groupid AND g.courseid = t.courseid JOIN __P__course h ON h.id = t.hostid WHERE t.courseid = __C__ AND h.visible = 0 AND h.fullname <> '' AND POSITION(h.fullname IN g.name) > 0 ORDER BY t.id;
SELECT 'RUN', id, origin, status, created, added, removed, excluded, skipped, blocked, timestart, timeend FROM __P__tool_adeleautogroup_run WHERE courseid = __C__ ORDER BY id;
