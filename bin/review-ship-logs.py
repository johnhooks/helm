"""Read the offline JSONL stream. Write full histories and flagged examples locally."""
import collections
import json
import pathlib
import random
import re
import statistics
import sys

rows = [json.loads(line) for line in sys.stdin]
out = pathlib.Path(sys.argv[1])
out.mkdir(parents=True, exist_ok=True)


def masked(text):
    # The narrator receives no ship or system names. Keep display labels outside text.
    return re.sub(r'\d+', '#', text.casefold())


def opening(text):
    return ' '.join(re.findall(r'[\w#’]+', masked(text))[:3])


def by(data, key):
    groups = collections.defaultdict(list)
    for row in data:
        groups[row[key]].append(row)
    return groups


def routine_direct(f):
    return (f['passages'] == f['attempts'] == 1 and f['waypoints'] == 0 and f['missedSweeps'] < 2
            and not f['emptySurveys'] and not f['miningRetry'] and not f['salvage'])


def subjects(data):
    # These are reading prompts for this English fixture. Inspect the actual lines, too.
    counts = collections.Counter()
    previous = {}
    for row in data:
        f, text = row['facts'], row['text'].lower()
        if f['powerStops'] == 1 and f['attempts'] >= 4:
            counts['interrupted'] += 1
            counts['power mentioned'] += 'power' in text and str(f['attempts']) in text
        if f['miningRetry']:
            counts['mining retries'] += 1
            counts['mining mentioned'] += bool(re.search(r'deposit|mining|extracted material', text))
        direct = routine_direct(f)
        if direct and f['discoveries']:
            counts['mixed'] += 1
            counts['both mentioned'] += 'discover' in text and ('passage' in text or 'route' in text)
        comparison = any(s in text for s in ('our last report here', 'our previous entry here', 'our last entry here listed'))
        counts['comparisons'] += comparison
        plain = direct and 'discover' not in text and not comparison
        for key in ('ship', 'star'):
            index = key, row[key]
            counts[key + ' consecutive direct reports'] += plain and previous.get(index, False)
            previous[index] = plain
    print('subjects', dict(counts))


def report(label, data, key):
    texts = [row[key] for row in data]
    normalized = list(map(masked, texts))
    starts = collections.Counter(map(opening, texts))
    phrases = collections.Counter()
    for line in normalized:
        words = re.findall(r'[\w#’]+', line)
        phrases.update(sorted({' '.join(words[i:i+5]) for i in range(len(words)-4)}))
    repeats = []
    openings = recent = consecutive = 0
    for entries in by(data, 'ship').values():
        history = [masked(row[key]) for row in entries]
        repeats.append(len(history) - len(set(history)))
        for i, line in enumerate(history):
            tail = history[max(0, i-12):i]
            recent += line in tail
            openings += opening(line) in map(opening, tail)
            consecutive += i > 0 and line == history[i-1]
    print(label, len(data), 'duplicate', len(data)-len(set(texts)), 'masked', len(data)-len(set(normalized)),
          'ship', sum(repeats), 'median', statistics.median(repeats), 'max', max(repeats),
          'last12', recent, 'adjacent', consecutive, 'opening12', openings)
    print('starts', starts.most_common(4), 'phrases', phrases.most_common(3))
    print('clusters', collections.Counter(normalized).most_common(4))
    with (out / (label + '-clusters.txt')).open('w') as file:
        for text, count in collections.Counter(normalized).most_common(15):
            print(count, text, file=file)
            for row in [r for r in data if masked(r[key]) == text][:5]:
                print(describe(row), file=file)


def describe(row):
    f = row['facts']
    facts = ' '.join(k + '=' + str(v) for k, v in f.items() if v and k not in ('voice', 'variation'))
    if row['quietDays'] >= 30:
        facts += f" gap={row['quietDays']}d"
    if row['otherSignatures'] >= 2:
        facts += f" signatures={row['otherSignatures']}"
    return f"{row['number']} S{row['ship']} @{row['star']} {f['voice']} {facts} | {row['text']} | {row['baseline'] or ''}"


def check(row, near):
    t = masked(row['text'])
    facts = row['facts']
    checks = {
        'powerStops': r'power',
        'salvage': r'wreck|salvage|haul|recovery|retriev',
        'firstVisit': r'^first (?:time|visit|recorded arrival)',
        'passages': r'route|passage|waypoint|chart',
        'discoveries': r'discover|findings|catalog|survey',
    }
    for field, pattern in checks.items():
        if not facts[field] and re.search(pattern, t):
            yield field
    if facts['firstArrival'] != t.startswith('first recorded arrival'):
        yield 'arrival'
    if facts['powerStops'] >= 2 and 'power' not in t:
        yield 'lostPower'
    if 'days' in t or '-day' in t:
        if row['quietDays'] < 30 or str(row['quietDays']) not in row['text']:
            yield 'silence'
    if 'other names' in t or 'distinct signatures' in t:
        if row['otherSignatures'] < 2 or str(row['otherSignatures']) not in row['text']:
            yield 'return'
    if near and t == near[-1]:
        yield 'adjacent'
    if not t or '%' in t or re.search(r'  |[!?\.]{2}', t):
        yield 'format'
    if t in near:
        yield 'repeat'
    if opening(t) in map(opening, near):
        yield 'opening'
    if t.split('. ')[-1] in [s.split('. ')[-1] for s in near]:
        yield 'ending'


subjects(rows)
print('single sentence', sum(len(re.findall(r'[.!?]', r['text'])) == 1 for r in rows),
      'power stories', sum(r['facts']['powerStops'] >= 2 for r in rows))
print('first arrivals', sum(r['facts']['firstArrival'] for r in rows),
      'reported', sum(r['text'].startswith('First recorded arrival') for r in rows),
      'gap notes', sum(bool(re.search(r'\d+[- ]day', r['text'])) for r in rows),
      'return notes', sum(bool(re.search(r'other names|distinct signatures', r['text'])) for r in rows))
report('all', rows, 'text')
shared = [r for r in rows if r['baseline']]
report('routes', shared, 'text')
report('original', shared, 'baseline')
for group in ('ship', 'star'):
    flags = collections.Counter()
    with (out / (group + '.txt')).open('w') as file:
        for name, entries in sorted(by(rows, group).items()):
            print('\n', group, name, file=file)
            tail = []
            for row in entries:
                tags = list(check(row, tail[-12:]))
                flags.update(tags)
                print(' '.join(tags), describe(row), file=file)
                tail.append(masked(row['text']))
    print(group, flags)
rng = random.Random(1729)
with (out / 'random.txt').open('w') as file:
    for group in ('ship', 'star'):
        groups = by(rows, group)
        for name in rng.sample(sorted(groups), min(5, len(groups))):
            entries = groups[name]
            start = rng.randrange(max(1, len(entries)-6))
            for row in entries[start:start+7]:
                print(describe(row), file=file)
            print(file=file)
