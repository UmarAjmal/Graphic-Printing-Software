<template>
  <div class="h-full w-full">
    <canvas ref="chartCanvas" :width="width" :height="height"></canvas>
  </div>
</template>

<script setup>
import { ref, onMounted, onUnmounted, watch, toRaw } from 'vue'
import {
  Chart as ChartJS,
  CategoryScale,
  LinearScale,
  PointElement,
  LineElement,
  LineController,
  BarController,
  DoughnutController,
  ArcElement,
  Title,
  Tooltip,
  Legend,
  BarElement,
  TimeScale,
  Filler
} from 'chart.js'
import 'chartjs-adapter-date-fns'

// Register Chart.js components
ChartJS.register(
  CategoryScale,
  LinearScale,
  PointElement,
  LineElement,
  LineController,
  BarController,
  DoughnutController,
  ArcElement,
  Title,
  Tooltip,
  Legend,
  BarElement,
  TimeScale,
  Filler
)

const props = defineProps({
  type: {
    type: String,
    default: 'line'
  },
  data: {
    type: Object,
    required: true
  },
  options: {
    type: Object,
    default: () => ({})
  },
  width: {
    type: Number,
    default: 400
  },
  height: {
    type: Number,
    default: 200
  }
})

const chartCanvas = ref(null)
let chartInstance = null

const cloneChartData = (raw) => {
  const plain = toRaw(raw)
  if (!plain || typeof plain !== 'object') return plain
  return {
    ...plain,
    labels: Array.isArray(plain.labels) ? [...plain.labels] : plain.labels,
    datasets: Array.isArray(plain.datasets)
      ? plain.datasets.map((ds) => {
          const d = toRaw(ds)
          return {
            ...d,
            data: Array.isArray(d.data) ? [...d.data] : d.data,
            backgroundColor: Array.isArray(d.backgroundColor) ? [...d.backgroundColor] : d.backgroundColor,
          }
        })
      : [],
  }
}

const createChart = () => {
  if (chartInstance) {
    chartInstance.destroy()
  }

  if (chartCanvas.value) {
    chartInstance = new ChartJS(chartCanvas.value, {
      type: props.type,
      data: cloneChartData(props.data),
      options: {
        responsive: true,
        maintainAspectRatio: false,
        ...props.options
      }
    })
  }
}

const updateChart = () => {
  if (chartInstance) {
    chartInstance.data = cloneChartData(props.data)
    chartInstance.update()
  }
}

watch(() => props.type, createChart)
watch(() => props.data, () => {
  if (!chartInstance) {
    createChart()
    return
  }
  updateChart()
}, { deep: true })

onMounted(() => {
  createChart()
})

onUnmounted(() => {
  if (chartInstance) {
    chartInstance.destroy()
  }
})
</script>