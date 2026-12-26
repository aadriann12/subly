import {
  ResponsiveContainer,
  AreaChart,
  Area,
  XAxis,
  YAxis,
  Tooltip,
  CartesianGrid,
} from "recharts";
export default function Trend({
  rows,
  label,
}: {
  rows: { key: string; value: number }[];
  label: string;
}) {
  return (
    <div style={{ height: 220, minWidth: 0 }}>
      <ResponsiveContainer>
        <AreaChart data={rows}>
          <CartesianGrid vertical={false} stroke="var(--line)" />
          <XAxis fontSize={11} dataKey="key" />
          <YAxis width={48} fontSize={11} />
          <Tooltip
            contentStyle={{ background: "var(--paper)", borderRadius: 10 }}
          />
          <Area
            name={label}
            type="monotone"
            dataKey="value"
            stroke="#009869"
            fill="#009869"
            fillOpacity={0.12}
            strokeWidth={3}
          />
        </AreaChart>
      </ResponsiveContainer>
    </div>
  );
}
