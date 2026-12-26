import Papa from "papaparse";
export function download(name: string, data: string, type = "text/plain") {
  const a = document.createElement("a");
  a.href = URL.createObjectURL(
    new Blob([data], { type: type + ";charset=utf-8" }),
  );
  a.download = name;
  a.click();
  setTimeout(() => URL.revokeObjectURL(a.href), 3000);
}
export const csv = (rows: object[]) =>
  Papa.unparse(rows, { escapeFormulae: true });
export function ics(rows: { date: string; name: string; id: string }[]) {
  const stamp =
    new Date().toISOString().replace(/[-:]/g, "").slice(0, 15) + "Z";
  const lines = [
    "BEGIN:VCALENDAR",
    "VERSION:2.0",
    "PRODID:-//Subly//Calendar//ES",
    "CALSCALE:GREGORIAN",
  ];
  for (const x of rows) {
    const day = x.date.replaceAll("-", "");
    lines.push(
      "BEGIN:VEVENT",
      // Preserve the original UID so calendar clients can recognize prior exports.
      "UID:" + x.id + "-" + day + "@subcontrol",
      "DTSTAMP:" + stamp,
      "DTSTART;VALUE=DATE:" + day,
      "SUMMARY:" + x.name.replace(/[\\,;]/g, "\\$&").replace(/[\r\n]+/g, "\\n"),
      "END:VEVENT",
    );
  }
  lines.push("END:VCALENDAR", "");
  return lines
    .map((line) => {
      let result = "",
        n = 0;
      for (const c of line) {
        const size = new TextEncoder().encode(c).length;
        if (n + size > 75) {
          result += "\r\n ";
          n = 1;
        }
        n += size;
        result += c;
      }
      return result;
    })
    .join("\r\n");
}
