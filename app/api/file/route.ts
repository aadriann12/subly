import { boundedBody, api, service, pool } from "@/lib/auth";
import { id } from "@/lib/model";
import sharp from "sharp";
export const GET = handle,
  POST = handle,
  DELETE = handle;
function handle(req: Request) {
  return api(req, async (uid) => {
    const params = new URL(req.url).searchParams,
      key = id.parse(params.get("id")),
      bucket = service().storage.from("receipts"),
      path = uid + "/" + key;
    if (req.method === "POST") {
      const sub = id.parse(params.get("sub")),
        logo = params.has("logo");
      if (
        !(
          await pool.query(
            "select 1 from sc.subscriptions where uid=$1 and id=$2",
            [uid, sub],
          )
        ).rowCount
      )
        throw Error("403");
      let bytes = (await boundedBody(req, 2097152)) as Buffer;
      if (bytes.length < 8) throw Error("409");
      let contentType = "application/pdf";
      if (logo || bytes.subarray(0, 5).toString() !== "%PDF-") {
        if (
          bytes.readUInt32BE(0) !== 0x89504e47 &&
          bytes.readUInt16BE(0) !== 0xffd8
        )
          throw Error("409");
        bytes = await sharp(bytes, { limitInputPixels: 16000000 })
          .resize({ width: logo ? 192 : 1800, withoutEnlargement: true })
          .png()
          .toBuffer();
        contentType = "image/png";
      }
      if (bytes.length > 2097152) throw Error("413");
      if ((await bucket.upload(path, bytes, { contentType })).error)
        throw Error("503");
      try {
        await pool.query(
          "insert into sc.attachments(uid,id,sub,data) values($1,$2,$3,$4)",
          [uid, key, sub, { logo, contentType }],
        );
      } catch (e) {
        await bucket.remove([path]);
        throw e;
      }
      return {};
    }
    const row = (
      await pool.query(
        "select data from sc.attachments where uid=$1 and id=$2",
        [uid, key],
      )
    ).rows[0];
    if (!row) throw Error("403");
    if (req.method === "DELETE") {
      if ((await bucket.remove([path])).error) throw Error("503");
      await pool.query("delete from sc.attachments where uid=$1 and id=$2", [
        uid,
        key,
      ]);
      return {};
    }
    const { data, error } = await bucket.download(path);
    if (error) throw Error("503");
    return new Response(data, {
      headers: {
        "Cache-Control": "private,no-store",
        "Content-Type": row.data.contentType,
        "Content-Disposition": row.data.logo
          ? "inline"
          : 'attachment; filename="receipt.' +
            (row.data.contentType === "image/png" ? "png" : "pdf") +
            '"',
      },
    });
  });
}
