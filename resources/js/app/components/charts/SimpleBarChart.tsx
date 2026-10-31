import { Chart, BarController, BarElement, CategoryScale, LinearScale, Tooltip, Legend } from 'chart.js';
import { useEffect, useRef } from 'react';

Chart.register(BarController, BarElement, CategoryScale, LinearScale, Tooltip, Legend);

type Dataset = {
    label: string;
    data: number[];
    backgroundColor?: string | string[];
};

type SimpleBarChartProps = {
    labels: string[];
    datasets: Dataset[];
    emptyLabel?: string;
};

export function SimpleBarChart({ labels, datasets, emptyLabel = 'No data' }: SimpleBarChartProps) {
    const canvasRef = useRef<HTMLCanvasElement | null>(null);
    const chartRef = useRef<Chart | null>(null);

    useEffect(() => {
        if (!canvasRef.current) {
            return;
        }

        chartRef.current?.destroy();

        if (labels.length === 0 || datasets.every((set) => set.data.every((value) => value === 0))) {
            return;
        }

        chartRef.current = new Chart(canvasRef.current, {
            type: 'bar',
            data: { labels, datasets },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { position: 'bottom' } },
                scales: {
                    x: { grid: { display: false } },
                    y: { beginAtZero: true, ticks: { precision: 0 } },
                },
            },
        });

        return () => {
            chartRef.current?.destroy();
            chartRef.current = null;
        };
    }, [labels, datasets]);

    const isEmpty =
        labels.length === 0 || datasets.every((set) => set.data.every((value) => value === 0));

    if (isEmpty) {
        return <p className="py-8 text-center text-sm text-zinc-500">{emptyLabel}</p>;
    }

    return (
        <div className="h-64">
            <canvas ref={canvasRef} />
        </div>
    );
}
