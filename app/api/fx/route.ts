import { api } from "@/lib/auth";
import { fx } from "@/lib/fx";
import { date } from "@/lib/model";
export function GET(req: Request) {
  return api(req, () =>
    fx(
      date
        .optional()
        .parse(new URL(req.url).searchParams.get("date") || undefined),
    ),
  );
}
