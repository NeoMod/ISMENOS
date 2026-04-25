<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import * as echarts from 'echarts/core';
import { BarChart, LineChart } from 'echarts/charts';
import { GridComponent, LegendComponent, TooltipComponent } from 'echarts/components';
import { CanvasRenderer } from 'echarts/renderers';
import type { DaySummary } from '../api';

echarts.use([BarChart, LineChart, GridComponent, LegendComponent, TooltipComponent, CanvasRenderer]);

const props = defineProps<{ days: DaySummary[]; dark: boolean }>();
const el = ref<HTMLDivElement | null>(null);
let chart: echarts.ECharts | null = null;

function render() {
  if (!el.value) return;
  chart ||= echarts.init(el.value);
  const labelColor = props.dark ? '#cbd5e1' : '#475569';
  chart.setOption({
    color: ['#1479f2', '#bfdbfe'],
    tooltip: { trigger: 'axis' },
    legend: {
      top: 0,
      right: 0,
      textStyle: { color: labelColor },
      data: ['Intake (ml)', 'Target (ml)'],
    },
    grid: { left: 42, right: 10, top: 48, bottom: 28 },
    xAxis: {
      type: 'category',
      data: props.days.map((day) => new Date(day.date + 'T00:00:00').toLocaleDateString([], { weekday: 'short' })),
      axisLine: { lineStyle: { color: '#cbd5e1' } },
      axisLabel: { color: labelColor },
    },
    yAxis: {
      type: 'value',
      axisLabel: { color: labelColor },
      splitLine: { lineStyle: { color: props.dark ? '#1e293b' : '#e2e8f0' } },
    },
    series: [
      {
        name: 'Target (ml)',
        type: 'bar',
        barWidth: 22,
        itemStyle: { borderRadius: [4, 4, 0, 0] },
        data: props.days.map((day) => day.target_ml),
      },
      {
        name: 'Intake (ml)',
        type: 'line',
        smooth: true,
        symbolSize: 8,
        lineStyle: { width: 3 },
        data: props.days.map((day) => day.effective_volume_ml),
      },
    ],
  });
}

function resize() {
  chart?.resize();
}

onMounted(() => {
  render();
  window.addEventListener('resize', resize);
});

onBeforeUnmount(() => {
  window.removeEventListener('resize', resize);
  chart?.dispose();
});

watch(() => [props.days, props.dark], render, { deep: true });
</script>

<template>
  <div ref="el" class="h-[260px] w-full"></div>
</template>
