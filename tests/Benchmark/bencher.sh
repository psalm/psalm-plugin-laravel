#!/usr/bin/env bash
# Bencher Bare Metal job (see tests/Benchmark/Dockerfile): times Psalm on the baked-in Monica
# and writes Bencher Metric Format JSON (latency in ns, peak memory in MB) to $1: `monica` keeps the
# whole history, `monica (Psalm X.Y)` repeats it under the series-* measures that bencher-track.yml
# gates, so a result is only compared with results of the same installed Psalm major.minor.
set -euo pipefail

: > /tmp/mem.txt
# ~47 s per run on intel-v1 against a 5 min free-tier job limit; bare metal noise is ~0.1%, so 2 runs suffice.
hyperfine --warmup 1 --runs 2 --ignore-failure --style basic --export-json /tmp/hyperfine.json \
    'bash /plugin/tests/Benchmark/run-psalm.sh /monica psalm-benchmark.xml /tmp/mem.txt'

# shellcheck disable=SC2016
php -r '
$h = json_decode(file_get_contents("/tmp/hyperfine.json"), true, 512, JSON_THROW_ON_ERROR)["results"][0];
foreach ($h["exit_codes"] as $code) {
    // 2 is Psalm reporting issues; 1 and signals are crashes.
    if ($code === 1 || $code >= 128) {
        fwrite(STDERR, "Psalm failed with exit code $code\n");
        exit(1);
    }
}
$installed = json_decode(file_get_contents("/monica/vendor/composer/installed.json"), true, 512, JSON_THROW_ON_ERROR);
$psalm = array_column($installed["packages"], "version_normalized", "name")["vimeo/psalm"] ?? "";
if (!preg_match("/^(\d+)\.(\d+)\./", $psalm, $series)) {
    fwrite(STDERR, "Cannot read the installed vimeo/psalm version (got \"$psalm\")\n");
    exit(1);
}
$ns = fn(float $s): float => $s * 1e9;
$latency = ["value" => $ns($h["mean"]), "lower_value" => $ns($h["mean"] - $h["stddev"]), "upper_value" => $ns($h["mean"] + $h["stddev"])];
$memory = ["value" => max(array_map("floatval", file("/tmp/mem.txt", FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES)))];
echo json_encode([
    "monica" => ["latency" => $latency, "peak-memory" => $memory],
    "monica (Psalm $series[1].$series[2])" => ["series-latency" => $latency, "series-peak-memory" => $memory],
], JSON_THROW_ON_ERROR);
' > "$1"
