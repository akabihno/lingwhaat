<?php

namespace App\Service\Metrics;

/**
 * Central registry of Prometheus metric names so every metric the app exposes is defined in one
 * place. These are the metric name only — PrometheusMetricsService prepends the
 * PrometheusMetricsService::NAMESPACE, so the scraped series is e.g.
 * "lingwhaat_wikipedia_articles_fetched_total".
 */
final class MetricName
{
    /**
     * Counter: total number of Wikipedia articles fetched and stored in the DB by the
     * parse-wikipedia-articles pipeline. Labelled by language, incremented only once a batch is
     * committed.
     * Monotonically increasing (per process/storage lifetime) — use rate() in Prometheus.
     */
    public const string WIKIPEDIA_ARTICLES_FETCHED_TOTAL = 'wikipedia_articles_fetched_total';
}
