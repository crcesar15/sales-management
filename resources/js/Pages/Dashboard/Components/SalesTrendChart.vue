<script setup lang="ts">
import { computed } from "vue";
import Chart from "primevue/chart";
import type { ChartOptions } from "chart.js";
import { useI18n } from "vue-i18n";
import moment from "moment-timezone";
import { useDashboardMoney } from "@/Composables/useDashboard";
import { useAuth } from "@/Composables/useAuth";
import { useLayout } from "@/Layouts/Components/Composables/useLayout";
import type { SalesTrend } from "@/Types/dashboard-types";

const props = defineProps<{ trend: SalesTrend }>();
const { t } = useI18n();
const { getSetting } = useAuth();
const { formatAmount } = useDashboardMoney();
const { isDarkMode } = useLayout();
const hasComparison = computed(() => props.trend.comparison_points.length > 0);
const intervals = computed(() => {
  const { points, comparison_points } = props.trend;
  return Array.from({ length: Math.max(points.length, comparison_points.length) }, (_, index) => ({
    current: points[index],
    previous: comparison_points[index],
  }));
});
const hasSales = computed(() => intervals.value.some(({ current, previous }) =>
  (current?.exact.sales ?? "0") !== "0" || (previous?.exact ?? "0") !== "0",
));

function intervalTime(at: string) {
  const format = getSetting("general", "datetime_format") ?? "YYYY-MM-DD HH:mm";
  return moment.parseZone(at).format(`${format} [UTC]Z`);
}

const chartData = computed(() => ({
  labels: hasComparison.value
    ? intervals.value.map((_, index) => String(index + 1))
    : props.trend.points.map(({ at }) => moment.parseZone(at).format(props.trend.granularity === "hour" ? "HH:mm Z" : "DD/MM")),
  datasets: [
    {
      label: t("Selected period"),
      data: intervals.value.map(({ current }) => current ? Number(current.exact.sales) : null),
      borderColor: isDarkMode.value ? "#92b8da" : "#00539b",
      backgroundColor: "transparent",
      borderWidth: 2.5,
      pointRadius: 2,
      tension: 0.15,
    },
    ...(hasComparison.value
      ? [
          {
            label: t("Comparison period"),
            data: intervals.value.map(({ previous }) => previous ? Number(previous.exact) : null),
            borderColor: isDarkMode.value ? "#94a3b8" : "#64748b",
            borderDash: [6, 5],
            borderWidth: 2,
            pointRadius: 2,
          },
        ]
      : []),
  ],
}));
const options = computed<ChartOptions<"line">>(() => ({
  responsive: true,
  maintainAspectRatio: false,
  animation: false,
  interaction: { intersect: false, mode: "index" },
  plugins: {
    legend: { display: true, position: "bottom", labels: { color: isDarkMode.value ? "#f8fafc" : "#1e293b", font: { family: getComputedStyle(document.body).fontFamily } } },
    tooltip: {
      callbacks: {
        label: (context) => {
          const { current, previous } = intervals.value[context.dataIndex];
          const at = context.datasetIndex === 0 ? current?.at : previous?.at;
          const amount = context.datasetIndex === 0 ? current?.exact.sales : previous?.exact;
          return at ? `${context.dataset.label} · ${intervalTime(at)}: ${formatAmount(amount ?? null)}` : "";
        },
      },
    },
  },
  scales: {
    x: {
      grid: { display: false },
      title: { display: hasComparison.value, text: t("Interval number"), color: isDarkMode.value ? "#f8fafc" : "#1e293b" },
      ticks: { color: isDarkMode.value ? "#94a3b8" : "#64748b", maxTicksLimit: 7 },
    },
    y: {
      beginAtZero: true,
      grid: { color: isDarkMode.value ? "#334155" : "#e2e8f0" },
      ticks: { color: isDarkMode.value ? "#94a3b8" : "#64748b", maxTicksLimit: 5 },
    },
  },
}));
</script>

<template>
  <section
    class="min-w-0 rounded-lg border border-surface-200 bg-surface-0 p-5 dark:border-surface-700 dark:bg-surface-800"
    aria-labelledby="sales-trend-title"
  >
    <h2 id="sales-trend-title" class="m-0 text-xl font-bold">{{ t("Sales trend") }}</h2>
    <p class="mb-4 mt-1 text-sm text-surface-600 dark:text-surface-300">{{ t("Fulfilled sales, excluding tax") }}</p>
    <Chart
      v-if="hasSales"
      type="line"
      :data="chartData"
      :options="options"
      class="h-64"
      :canvas-props="{ role: 'img', 'aria-label': t('Net sales by reporting interval') }"
    />
    <div v-else class="flex h-64 flex-col items-center justify-center gap-2 text-center text-surface-600 dark:text-surface-300">
      <i class="fa fa-chart-line text-2xl" aria-hidden="true" />
      <p class="m-0 font-medium">{{ t("No sales in this period") }}</p>
      <p class="m-0 text-sm">{{ t("Fulfilled sales will appear here. Try another date range.") }}</p>
    </div>
    <details v-if="hasSales" class="mt-3 text-sm">
      <summary class="cursor-pointer text-primary-700 dark:text-primary-200">{{ t("View chart data") }}</summary>
      <div class="mt-2 max-h-52 overflow-auto">
        <table class="w-full text-left tabular-nums">
          <caption class="sr-only">{{ t("Net sales by reporting interval") }}</caption>
          <thead>
            <tr>
              <th v-if="hasComparison" scope="col" class="py-2">{{ t("Interval number") }}</th>
              <th scope="col" class="py-2">{{ t(hasComparison ? "Selected period" : "Time") }}</th>
              <th scope="col" class="text-right">{{ t("Net sales") }}</th>
              <th v-if="hasComparison" scope="col">{{ t("Comparison period") }}</th>
              <th v-if="hasComparison" scope="col" class="text-right">{{ t("Net sales") }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="({ current, previous }, index) in intervals" :key="current?.at ?? previous?.at">
              <th v-if="hasComparison" scope="row" class="py-1 font-normal">{{ index + 1 }}</th>
              <td class="py-1">
                <time v-if="current" :datetime="current.at">{{ intervalTime(current.at) }}</time>
                <span v-else>—</span>
              </td>
              <td class="text-right">{{ formatAmount(current?.exact.sales ?? null) }}</td>
              <td v-if="hasComparison">
                <time v-if="previous" :datetime="previous.at">{{ intervalTime(previous.at) }}</time>
                <span v-else>—</span>
              </td>
              <td v-if="hasComparison" class="text-right">{{ formatAmount(previous?.exact ?? null) }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </details>
  </section>
</template>
