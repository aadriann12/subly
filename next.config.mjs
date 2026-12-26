const config = {
  devIndicators: false,
  poweredByHeader: false,
  async redirects() {
    return [
      {
        source: "/:path*",
        has: [{ type: "host", value: "subcontrol-blush\\.vercel\\.app" }],
        destination: "https://subly-es.vercel.app/:path*",
        permanent: true,
      },
    ];
  },
  async headers() {
    return [
      {
        source: "/:path*",
        headers: Object.entries({
          "X-Content-Type-Options": "nosniff",
          "Referrer-Policy": "no-referrer",
          "Permissions-Policy": "camera=(), microphone=(), geolocation=()",
          "X-Frame-Options": "DENY",
        }).map(([key, value]) => ({ key, value })),
      },
      {
        source: "/(api|auth|panel|admin)/:path*",
        headers: [{ key: "Cache-Control", value: "private,no-store" }],
      },
    ];
  },
};
export default config;
