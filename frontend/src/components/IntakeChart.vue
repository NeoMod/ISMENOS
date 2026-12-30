<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import * as echarts from 'echarts/core';
import { BarChart } from 'echarts/charts';
import { GridComponent, MarkLineComponent, TooltipComponent } from 'echarts/components';
import { CanvasRenderer } from 'echarts/renderers';
import type { DaySummary } from '../api';
import { dayLabel } from '../format';
import { formatVolume, isDark, profile } from '../store';

echarts.use([BarChart, GridComponent, MarkLineComponent, TooltipComponent, CanvasRenderer]);

const props = defineProps<{ days: DaySummary[] }>();
const el = ref<HTMLDivElement | null>(null);
let chart: echarts.ECharts | null = null;
let observer: ResizeObserver | null = null;

const summary = computed(() => {
  const reached = props.days.filter((day) => day.effective_volume_ml >= day.target_ml).length;
  return `Water per day over ${props.days.length} days. Daily target reached on ${reached}. The table below lists every day.`;
});

function render() {
  if (!el.value || !props.days.length) return;
  chart ||= echarts.init(el.value);

  const dark = isDark.value;
  const muted = dark ? '#94a3b8' : '#64748b';
  const inUnit = (ml: number) => (profile.value.preferred_unit === 'oz' ? ml / 29.5735 : ml);
  const target = props.days[props.days.length - 1].target_ml;
  const week = props.days.length <= 7;

  chart.setOption({
    animation: !window.matchMedia('(prefers-reduced-motion: reduce)').matches,
    animationDuration: 500,
    textStyle: { fontFamily: getComputedStyle(el.value).fontFamily },
    grid: { left: 4, right: 4, top: 12, bottom: 4, outerBoundsMode: 'same' },
    tooltip: {
      trigger: 'axis',
      confine: true,
      axisPointer: { type: 'shadow', shadowStyle: { color: dark ? 'rgba(148, 163, 184, 0.14)' : 'rgba(100, 116, 139, 0.1)' } },
      backgroundColor: dark ? '#1e293b' : '#ffffff',
      borderColor: dark ? '#334155' : '#e2e8f0',
      textStyle: { color: dark ? '#f8fafc' : '#0f172a' },
      formatter: (items: unknown) => {
        const day = props.days[(items as { dataIndex: number }[])[0].dataIndex];
        return `<strong>${formatVolume(day.effective_volume_ml)}</strong> of ${formatVolume(day.target_ml)}<br><span style="color:${muted}">${dayLabel(day.date)} · ${Math.round(day.percent)}%</span>`;
      },
    },
    xAxis: {
      type: 'category',
      data: props.days.map((day) => new Date(`${day.date}T00:00:00`).toLocaleDateString([], week ? { weekday: 'short' } : { day: 'numeric', month: 'short' })),
      axisLine: { lineStyle: { color: dark ? '#334155' : '#cbd5e1' } },
      axisTick: { show: false },
      axisLabel: { color: muted, hideOverlap: true },
    },
    yAxis: {
      type: 'value',
      // Keeps the target line in view on days when little was logged.
      max: (range: { max: number }) => (range.max < inUnit(target) ? Math.ceil(inUnit(target) * 1.1) : null) as number,
      splitNumber: 4,
      axisLabel: { color: muted, showMaxLabel: false },
      splitLine: { lineStyle: { color: dark ? '#1e293b' : '#e2e8f0' } },
    },
    series: [{
      type: 'bar',
      barMaxWidth: week ? 40 : 24,
      barCategoryGap: '25%',
      itemStyle: { color: '#1479f2', borderRadius: [4, 4, 0, 0] },
      emphasis: { itemStyle: { color: '#3b93ff' } },
      data: props.days.map((day) => inUnit(day.effective_volume_ml)),
      markLine: {
        silent: true,
        symbol: 'none',
        lineStyle: { color: muted, width: 1.5, type: [6, 4] },
        // Named in the card header; a label here would sit on top of the bars.
        label: { show: false },
        data: [{ yAxis: inUnit(target) }],
      },
    }],
  });
}

onMounted(() => {
  render();
  observer = new ResizeObserver(() => chart?.resize());
  observer.observe(el.value!);
});

onBeforeUnmount(() => {
  observer?.disconnect();
  chart?.dispose();
});

watch([() => props.days, isDark, () => profile.value.preferred_unit], render);
</script>

<template>
  <div ref="el" class="h-64 w-full lg:h-80" role="img" :aria-label="summary" />
</template>
