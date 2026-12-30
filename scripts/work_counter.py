#!/usr/bin/env python3
"""Persistent work-cycle/weekly counts. This tool cannot read subscription credits."""
import argparse
import datetime as dt
import json
from pathlib import Path
import re
import xml.etree.ElementTree as ET
from zoneinfo import ZoneInfo

DEFAULT_LEDGER = Path(__file__).resolve().parents[1] / 'docs' / 'work-counter.json'
ZONE = ZoneInfo('Africa/Casablanca')


def now():
    return dt.datetime.now(dt.timezone.utc).replace(microsecond=0).isoformat()


def iso_week(instant):
    stamp = dt.datetime.fromisoformat(instant).astimezone(ZONE).isocalendar()
    return f'{stamp.year}-W{stamp.week:02d}'


def active_cycle(data):
    return next((c for c in reversed(data['cycles']) if c['endedAt'] is None), None)


def summary(data, week=None):
    week = week or iso_week(now())
    cycle = active_cycle(data) or (data['cycles'][-1] if data['cycles'] else None)
    return {
        'cycleActive': cycle is not None and cycle['endedAt'] is None,
        'cycleId': cycle['id'] if cycle else None,
        'cycleCompleted': sum(t['cycleId'] == cycle['id'] for t in data['tasks']) if cycle else 0,
        'week': week,
        'weeklyCompleted': sum(iso_week(t['completedAt']) == week for t in data['tasks']),
        'totalCompleted': len(data['tasks']),
        'timezone': data['timezone'],
    }


def save(path, data):
    # Write a replacement file before replacing the ledger, avoiding a partial JSON save.
    path.parent.mkdir(parents=True, exist_ok=True)
    temporary = path.with_suffix('.json.new')
    temporary.write_text(json.dumps(data, ensure_ascii=False, indent=2) + '\n')
    temporary.replace(path)
    s = summary(data)
    lines = [
        '# عدّاد الخدمة', '',
        f"- الدورة الحالية: **{s['cycleCompleted']} تاش مكتملة**.",
        f"- الأسبوع {s['week']}: **{s['weeklyCompleted']} تاش مكتملة**.",
        f"- المجموع منذ بداية العدّ: **{s['totalCompleted']}**.",
        f"- بداية العدّ: {data['startedAt']}، ابتداءً من بعد {data['baselineCheckpoint']}.",
        '- الأسبوع من الاثنين للأحد بتوقيت المغرب (Africa/Casablanca).', '',
        'التاش هي تعديل واضح أو حزمة مترابطة كملت، دازت اختباراتها وتحفظات فـGit. '
        'الاختبارات المرتبطة بها وإعادتها ما كتتحسبش كتاشات إضافية. '
        'الأخطاء والتاشات اللي مازال خدامة ما كتدخلش فعدد المكتمل. '
        'إعداد هاد العدّاد ما كيتحسبش تاش على راسو.', '',
        'العدّاد ما عندوش وصول لرصيد الاشتراك. نهاية الرصيد كتتسجل غير ملي المستخدم '
        'يخبر بها؛ انقطاع الجلسة أو إعادة تشغيل البيئة ما كيعنيش أن الرصيد سالا. '
        'بداية دورة جديدة كتكون بتوجيه المستخدم، والمجموع الأسبوعي والتاريخ كيبقاو محفوظين.', '',
        'هاد عدّاد للإنتاجية فقط: ما كيوقفش الخدمة عند 20 ولا كيشغّل الاختبار الشامل.', '',
        '## التاشات المكتملة', '',
        '| التاش | الدورة | تاريخ الإكمال (UTC) | النسخة |',
        '|---|---|---|---|',
    ]
    for t in data['tasks']:
        label = t['title'].replace('|', '\\|').replace('\n', ' ')
        lines.append(f"| {t['id']} — {label} | {t['cycleId']} | {t['completedAt']} | {t['commit'][:12]} |")
    if not data['tasks']:
        lines.append('| مازال حتى تاش ما كملات من بعد بداية العدّ | — | — | — |')
    lines.extend(['', 'المصدر: `work-counter.json`. الاستعمال:', '',
                  '```sh', 'python3 scripts/work_counter.py status',
                  'python3 scripts/work_counter.py start --new --label "دورة جديدة"',
                  'python3 scripts/work_counter.py complete 2.86 --title "وصف التعديل" --commit SHA --report /workspace/phase-2-logs/NAME.xml',
                  'python3 scripts/work_counter.py finish --reason credits_exhausted', '```', ''])
    path.with_suffix('.md').write_text('\n'.join(lines))


def report_evidence(path):
    exit_file = path.with_suffix('.exit')
    if exit_file.read_text().strip() != '0':
        raise ValueError(f'Test command did not exit successfully: {exit_file}')
    root = ET.parse(path).getroot()
    suites = [root] if root.get('tests') is not None else root.findall('testsuite')
    if not suites:
        raise ValueError('JUnit report has no test totals')
    counts = {k: sum(int(s.get(k, '0')) for s in suites) for k in ('tests', 'assertions', 'errors', 'failures', 'skipped')}
    if counts['tests'] <= 0 or any(counts[k] for k in ('errors', 'failures', 'skipped')):
        raise ValueError('Only completed checks without errors, failures or skips qualify')
    return {'junit': str(path.resolve()), 'exitFile': str(exit_file.resolve()), **counts}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--ledger', type=Path, default=DEFAULT_LEDGER)
    commands = parser.add_subparsers(dest='command', required=True)
    start = commands.add_parser('start')
    start.add_argument('--new', action='store_true')
    start.add_argument('--label', default='دورة الخدمة')
    status = commands.add_parser('status')
    status.add_argument('--week')
    done = commands.add_parser('complete')
    done.add_argument('id')
    done.add_argument('--title', required=True)
    done.add_argument('--commit', required=True)
    done.add_argument('--report', action='append', type=Path, required=True)
    finish = commands.add_parser('finish')
    finish.add_argument('--reason', choices=['credits_exhausted', 'user_pause', 'work_completed'], required=True)
    args = parser.parse_args()
    try:
        data = json.loads(args.ledger.read_text()) if args.ledger.exists() else {
            'schemaVersion': 1, 'startedAt': now(), 'timezone': 'Africa/Casablanca',
            'baselineCheckpoint': '2.85', 'cycles': [], 'tasks': [],
        }
        if args.command == 'status':
            if args.week and not re.fullmatch(r'\d{4}-W(?:0[1-9]|[1-4]\d|5[0-3])', args.week):
                raise ValueError('Use an ISO week such as 2026-W53')
            print(json.dumps(summary(data, args.week), ensure_ascii=False))
            return
        cycle = active_cycle(data)
        if args.command == 'start':
            if cycle and not args.new:
                print(json.dumps(summary(data), ensure_ascii=False))
                return
            stamp = now()
            if cycle:
                cycle.update(endedAt=stamp, endReason='user_started_new_cycle')
            data['cycles'].append({'id': f"cycle-{len(data['cycles'])+1:03d}", 'label': args.label,
                                   'startedAt': stamp, 'endedAt': None, 'endReason': None})
        elif args.command == 'complete':
            if not cycle:
                raise ValueError('Start a work cycle before recording completion')
            if not re.fullmatch(r'[A-Za-z0-9][A-Za-z0-9._-]{0,79}', args.id):
                raise ValueError('Use a stable task identifier')
            if not re.fullmatch(r'[a-fA-F0-9]{40}', args.commit) or not args.title.strip():
                raise ValueError('A full Git commit and nonempty title are required')
            evidence = [report_evidence(p) for p in args.report]
            previous = next((t for t in data['tasks'] if t['id'] == args.id), None)
            if previous:
                if previous['commit'] != args.commit or previous['title'] != args.title.strip():
                    raise ValueError('This task ID already identifies another saved completion')
                print(json.dumps(summary(data), ensure_ascii=False))
                return
            data['tasks'].append({'id': args.id, 'title': args.title.strip(), 'cycleId': cycle['id'],
                                  'completedAt': now(), 'commit': args.commit, 'verification': evidence})
        elif args.command == 'finish':
            if not cycle:
                raise ValueError('No active cycle to finish')
            cycle.update(endedAt=now(), endReason=args.reason)
        save(args.ledger, data)
        print(json.dumps(summary(data), ensure_ascii=False))
    except (OSError, ValueError, ET.ParseError) as error:
        parser.exit(1, f'{error}\n')


if __name__ == '__main__':
    main()
