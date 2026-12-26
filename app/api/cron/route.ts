import { gateway } from "@/lib/gateway";
export const maxDuration = 300;
export function GET(req: Request) {
  return gateway(req, "/cron");
}
