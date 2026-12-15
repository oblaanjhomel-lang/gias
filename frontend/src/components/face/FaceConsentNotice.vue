<script setup lang="ts">
/**
 * What a student agrees to for photo check-in (RA 10173: a face template is sensitive personal
 * information). If this text changes, change backend config gias.face.consent_version too.
 */
defineProps<{ version: string }>()

const heading = 'font-mono text-[10.5px] font-medium tracking-[0.08em] text-ink/70 uppercase'
</script>

<template>
  <div class="space-y-3 text-sm leading-relaxed text-ink">
    <section>
      <h3 :class="heading">What we collect</h3>
      <p class="mt-0.5">
        A selfie, and a face template: a list of numbers that describes your face, worked out on
        your device from the selfie. Later, each photo check-in also takes a photo with the time and
        your location.
      </p>
    </section>
    <section>
      <h3 :class="heading">Why</h3>
      <p class="mt-0.5">
        To confirm it’s really you when you check in at your partner site, so your attendance is
        verified automatically and your partner only reviews the exceptions.
      </p>
    </section>
    <section>
      <h3 :class="heading">Who sees it</h3>
      <p class="mt-0.5">
        Your selfie: you, your program’s OJT Coordinator and the GIAS administrator. The face
        template is never shown to anyone; it’s stored encrypted and used only to compare your
        check-in photos.
      </p>
    </section>
    <section>
      <h3 :class="heading">When it’s deleted</h3>
      <p class="mt-0.5">
        When you withdraw your consent (any time, from your Photo check-in page), when a newer
        selfie replaces it or your coordinator returns it, and when your account is deactivated.
        Check-in photos are deleted 90 days after your deployment closes.
      </p>
    </section>
    <section>
      <h3 :class="heading">It’s your choice</h3>
      <p class="mt-0.5">
        Photo check-in is optional. Without it you log your time by hand and your partner verifies
        each day.
      </p>
    </section>
    <p class="font-mono text-[11px] text-ink/60">
      Data Privacy Act of 2012 (RA 10173) · consent version {{ version }}
    </p>
  </div>
</template>
