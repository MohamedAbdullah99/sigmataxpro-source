"use client";

import { Suspense } from "react";
import { useSearchParams } from "next/navigation";

function ThankYouContent() {
  const params = useSearchParams();
  const orderId = params.get("order_id");

  return (
    <div className="v4-bg" style={{ minHeight: "100vh", display: "flex", alignItems: "center", justifyContent: "center" }}>
      <div className="container-narrow" style={{ textAlign: "center", padding: "60px 0" }}>
        <div style={{ fontSize: 64, marginBottom: 16 }}>&#10003;</div>
        <h1 style={{ fontSize: 32, fontWeight: 900, marginBottom: 8 }}>Order Confirmed!</h1>
        <p style={{ color: "#515a63", fontSize: 16, marginBottom: 8 }}>
          {orderId ? `Order #${orderId}` : "Your order"} has been placed successfully.
        </p>
        <p style={{ color: "#515a63", fontSize: 14, marginBottom: 32 }}>
          You will receive an email confirmation shortly.
        </p>
        <a href="/" className="btn-gold" style={{ padding: "14px 36px", fontSize: 15, display: "inline-block" }}>
          Continue Browsing
        </a>
      </div>
    </div>
  );
}

export default function ThankYouPage() {
  return (
    <Suspense fallback={
      <div className="v4-bg" style={{ minHeight: "100vh", display: "flex", alignItems: "center", justifyContent: "center" }}>
        <p style={{ color: "#515a63" }}>Loading…</p>
      </div>
    }>
      <ThankYouContent />
    </Suspense>
  );
}
