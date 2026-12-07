<template>
  <div class="booking-page">
    <Breadcrumbs :items="breadcrumbItems" />

    <!-- Confirmation Banner when completed -->
    <div v-if="bookingConfirmed" class="confirmed-wrap in">
      <div class="confirmed-card">
        <div class="ok-icon-circle">
          <AppIcon name="check" :size="36" :stroke-width="2.5" />
        </div>
        <span class="pending-pill">جاري التأكيد</span>
        <h2>تم استلام طلب حجز الصيانة بنجاح!</h2>
        <p class="ref-text">
          رقم الحجز: <b>#{{ bookingRef }}</b>
        </p>
        <p class="desc">
          طلبك ليوم <b>{{ selectedDay.name }} {{ selectedDay.num }} {{ selectedDay.month }}</b> الساعة <b>{{ selectedTime }}</b>
          تم تسجيله بحالة <b>جاري التأكيد</b>.
          <template v-if="depositRequired">
            سيتم مراجعة إيصال عربون جدية الحجز ({{ depositAmountFormatted }}) وتأكيد الموعد في أسرع وقت.
          </template>
          <template v-else>
            هنراجع الميعاد ونأكدهولك على لوحة حسابك ونتواصل معاك.
          </template>
        </p>
        <div class="confirmed-actions">
          <RouterLink to="/account?tab=bookings" class="btn">
            متابعة حالة الحجز
          </RouterLink>
          <button type="button" class="btn o" @click="resetBooking">
            حجز صيانة أخرى
          </button>
        </div>
      </div>
    </div>

    <!-- Step 0: Quick Inline Auth Gate if visitor is not logged in -->
    <div v-else-if="!userStore.isAuthenticated" class="auth-gate-wrap in">
      <div class="auth-gate-card">
        <div class="auth-gate-head">
          <span class="step-badge">خطوة سريعة قبل اختيار الموعد</span>
          <h1>احجز موعد صيانة في جراج أبو يوسف</h1>
          <p>سجّل حسابك في 10 ثواني برقم الموبايل عشان تقدر تختار الميعاد وتتابع حالة موتوسيكلك لحظة بلحظة.</p>
        </div>

        <div class="auth-tabs" role="tablist">
          <button
            type="button"
            role="tab"
            :aria-selected="authMode === 'register'"
            class="auth-tab"
            :class="{ on: authMode === 'register' }"
            @click="authMode = 'register'; authError = ''"
          >
            حساب جديد (سريع)
          </button>
          <button
            type="button"
            role="tab"
            :aria-selected="authMode === 'login'"
            class="auth-tab"
            :class="{ on: authMode === 'login' }"
            @click="authMode = 'login'; authError = ''"
          >
            عندي حساب بالفعل
          </button>
        </div>

        <form v-if="authMode === 'register'" class="auth-form" @submit.prevent="handleQuickRegister">
          <FormField
            id="bk-reg-name"
            label="الاسم"
            v-model="regName"
            placeholder="مثال: أحمد محمد"
            required
          />
          <FormField
            id="bk-reg-phone"
            label="رقم الموبايل"
            type="tel"
            v-model="regPhone"
            placeholder="01012345678"
            required
          />
          <FormField
            id="bk-reg-pass"
            label="كلمة المرور (6 حروف أو أرقام على الأقل)"
            type="password"
            v-model="regPassword"
            placeholder="••••••"
            required
          />
          <div v-if="authError" class="submit-error">{{ authError }}</div>
          <button type="submit" class="btn full lg-btn" :disabled="authSubmitting">
            {{ authSubmitting ? 'جاري التسجيل...' : 'تسجيل والمتابعة لاختيار الموعد' }}
          </button>
        </form>

        <form v-else class="auth-form" @submit.prevent="handleQuickLogin">
          <FormField
            id="bk-login-phone"
            label="رقم الموبايل"
            type="tel"
            v-model="loginPhone"
            placeholder="01012345678"
            required
          />
          <FormField
            id="bk-login-pass"
            label="كلمة المرور"
            type="password"
            v-model="loginPassword"
            placeholder="••••••"
            required
          />
          <div v-if="authError" class="submit-error">{{ authError }}</div>
          <button type="submit" class="btn full lg-btn" :disabled="authSubmitting">
            {{ authSubmitting ? 'جاري الدخول...' : 'دخول والمتابعة لاختيار الموعد' }}
          </button>
        </form>
      </div>
    </div>

    <!-- Main Booking Flow (Authenticated User) -->
    <div v-else class="book in">
      <div class="booking-flow">
        <div class="booking-top-bar">
          <div>
            <h1 class="page-title">حجز موعد صيانة</h1>
            <p class="welcome-sub">أهلاً يا <b>{{ userStore.userName || 'كابتن' }}</b> · اختر الموتوسيكل والخدمة والميعاد المناسب</p>
          </div>
        </div>

        <!-- Step 1: Motorcycle -->
        <div class="box">
          <div class="box-head-row">
            <h3>1. اختر الموتوسيكل</h3>
            <button
              type="button"
              class="btn o sm"
              @click="showNewBikeForm = !showNewBikeForm"
            >
              {{ showNewBikeForm ? 'إلغاء' : '+ إضافة موتوسيكل جديد' }}
            </button>
          </div>

          <!-- Inline Add New Bike to Account -->
          <div v-if="showNewBikeForm" class="new-bike-panel">
            <h4>إضافة موتوسيكل جديد لحسابك</h4>
            <div class="new-bike-grid">
              <div class="fld">
                <label for="new-bk-model">الموديل</label>
                <select id="new-bk-model" v-model="newBikeModel" class="form-select-full">
                  <option v-for="m in storeConfig.models" :key="m" :value="m">{{ m }}</option>
                  <option value="__other__">موديل آخر (اكتب اسم الموديل)</option>
                </select>
              </div>
              <div v-if="newBikeModel === '__other__'" class="fld">
                <label for="new-bk-custom-model">اكتب اسم وموديل الموتوسيكل *</label>
                <input
                  id="new-bk-custom-model"
                  v-model="newBikeCustomModel"
                  type="text"
                  class="form-input-full"
                  placeholder="مثال: Benelli VLM 200 أو Honda CBR"
                />
              </div>
              <div class="fld">
                <label for="new-bk-year">سنة الصنع</label>
                <select id="new-bk-year" v-model.number="newBikeYear" class="form-select-full">
                  <option v-for="y in storeConfig.years" :key="y" :value="y">{{ y }}</option>
                </select>
              </div>
              <div class="fld">
                <label for="new-bk-plate">رقم اللوحة *</label>
                <input id="new-bk-plate" v-model="newBikePlate" type="text" required class="form-input-full" placeholder="مثال: س ط ع 1234" />
              </div>
              <div class="fld">
                <label for="new-bk-odo">قراءة العداد (كم)</label>
                <input id="new-bk-odo" v-model.number="newBikeOdo" type="number" min="0" class="form-input-full" placeholder="مثال: 8500" />
              </div>
            </div>
            <div v-if="newBikeError" class="submit-error" style="margin-top: 8px;">{{ newBikeError }}</div>
            <div class="new-bike-actions">
              <button type="button" class="btn sm" :disabled="savingNewBike" @click="handleSaveNewBike">
                {{ savingNewBike ? 'جاري الحفظ...' : 'حفظ واختيار الموتوسيكل' }}
              </button>
            </div>
          </div>

          <!-- Saved bikes list -->
          <div v-if="userStore.userBikes && userStore.userBikes.length > 0" class="rad-list">
            <RadioCard
              v-for="b in userStore.userBikes"
              :key="b.id"
              name="bike-choice"
              v-model="bikeChoice"
              :value="b.id"
              :title="b.model + ' · ' + b.year"
              :desc="(b.plate ? b.plate + ' · ' : '') + Number(b.odo || 0).toLocaleString('en') + ' كم'"
            />
          </div>
          <div v-else-if="!showNewBikeForm" class="no-bikes-hint">
            لا يوجد موتوسيكل مسجّل في حسابك بعد. اضغط <b>"+ إضافة موتوسيكل جديد"</b> بالأعلى لحفظه في حسابك، أو أدخل بياناته بالأسفل:
          </div>

          <div style="margin-top: 10px">
            <RadioCard
              name="bike-choice"
              v-model="bikeChoice"
              value="custom"
              title="موتوسيكل آخر (بدون حفظ)"
              desc="اكتب الموديل وقراءة العداد لهذه الزيارة فقط"
            />
          </div>

          <div v-if="bikeChoice === 'custom'" class="custom-bike-inputs">
            <FormField label="موديل الموتوسيكل" id="booking-custom-model">
              <select id="booking-custom-model" v-model="customModel" class="form-select-full">
                <option v-for="m in storeConfig.models" :key="m" :value="m">
                  {{ m }}
                </option>
                <option value="__other__">موديل آخر (اكتب اسم الموديل)</option>
              </select>
            </FormField>
            <FormField v-if="customModel === '__other__'" label="اكتب اسم وموديل الموتوسيكل *" id="booking-custom-other-model">
              <input
                id="booking-custom-other-model"
                type="text"
                v-model="customOtherModel"
                placeholder="مثال: Benelli VLM 200 أو Haojue"
                class="form-input-full"
              />
            </FormField>
            <FormField label="قراءة العداد الحالية (كم)" id="booking-custom-odo">
              <input
                id="booking-custom-odo"
                type="number"
                v-model.number="customOdo"
                placeholder="مثال: 12000"
                class="form-input-full"
              />
            </FormField>
          </div>
        </div>

        <!-- Step 2: Service Selection -->
        <div class="box">
          <h3>2. اختر الخدمة المطلوبة</h3>
          <div v-if="loadingServices" class="svs">
            <div v-for="i in 4" :key="i" class="service-skeleton"></div>
          </div>
          <div v-else-if="serviceError" style="padding: 16px 0; text-align: center;">
            <p style="color: var(--sale); margin-bottom: 8px;">{{ serviceError }}</p>
            <button type="button" class="btn sm o" @click="loadServices">إعادة المحاولة</button>
          </div>
          <div v-else class="svs">
            <RadioCard
              v-for="svc in serviceList"
              :key="svc.id"
              name="service"
              :model-value="selectedService?.id"
              :value="svc.id"
              :title="svc.name"
              :desc="svc.desc"
              @update:model-value="selectedService = svc"
            />
          </div>
        </div>

        <!-- Step 3: Modern Interactive Monthly Calendar + Time Slots -->
        <div class="box">
          <div class="date-header">
            <h3>3. اليوم والميعاد المتاح</h3>
            <div class="cal-nav">
              <button
                type="button"
                class="cal-nav-btn"
                aria-label="الشهر السابق"
                :disabled="!canGoPrevMonth"
                @click="shiftCalendarMonth(-1)"
              >
                ‹
              </button>
              <span class="month-label">{{ calendarMonthLabel }}</span>
              <button
                type="button"
                class="cal-nav-btn"
                aria-label="الشهر التالي"
                @click="shiftCalendarMonth(1)"
              >
                ›
              </button>
            </div>
          </div>

          <div class="modern-cal-wrap">
            <!-- Calendar Month Grid -->
            <div class="cal-box">
              <div class="cal-weekdays">
                <span>سبت</span>
                <span>أحد</span>
                <span>اثنين</span>
                <span>ثلاثاء</span>
                <span>أربعاء</span>
                <span>خميس</span>
                <span>جمعة</span>
              </div>

              <div v-if="calendarLoading" class="cal-grid cal-loading">
                <div v-for="i in 28" :key="i" class="cal-cell-skel"></div>
              </div>
              <div v-else class="cal-grid" role="grid" aria-label="تقويم الحجز">
                <template v-for="(cell, idx) in calendarCells" :key="cell ? cell.date : `blank-${idx}`">
                  <div v-if="!cell" class="cal-cell-blank"></div>
                  <button
                    v-else
                    type="button"
                    class="cal-cell"
                    :class="{
                      on: selectedDay.dateString === cell.date,
                      available: cell.status === 'available',
                      full: cell.status === 'full',
                      closed: cell.status === 'closed',
                      disabled: cell.status === 'disabled'
                    }"
                    :disabled="cell.status !== 'available'"
                    :aria-pressed="selectedDay.dateString === cell.date"
                    :title="cell.note || (cell.status === 'closed' ? 'مغلق / إجازة' : cell.status === 'full' ? 'ممتلئ' : 'متاح للحجز')"
                    @click="selectCalendarDay(cell)"
                  >
                    <span class="cal-day-num">{{ cell.day }}</span>
                    <span
                      class="cal-dot"
                      :class="{
                        green: cell.status === 'available',
                        amber: cell.status === 'full',
                        red: cell.status === 'closed'
                      }"
                    ></span>
                  </button>
                </template>
              </div>

              <div class="cal-legend">
                <span><i class="cal-dot green"></i> متاح</span>
                <span><i class="cal-dot amber"></i> ممتلئ</span>
                <span><i class="cal-dot red"></i> مغلق / إجازة</span>
              </div>
            </div>

            <!-- Slots Panel for Selected Date -->
            <div class="slots-panel">
              <div class="slots-panel-head">
                <b>{{ selectedDay.name }} {{ selectedDay.num }} {{ selectedDay.month }}</b>
                <span v-if="selectedDayNote" class="day-note-badge">{{ selectedDayNote }}</span>
              </div>

              <div v-if="slotsLoading" class="slots-state">
                جاري تحميل المواعيد المتاحة...
              </div>
              <div v-else-if="slotsError" class="slots-state">
                <p style="color: var(--sale); margin-bottom: 8px;">{{ slotsError }}</p>
                <button type="button" class="btn sm o" @click="loadSlots(selectedDay.dateString)">إعادة المحاولة</button>
              </div>
              <div v-else-if="timeSlots.length === 0 || timeSlots.every(s => s.off)" class="slots-state">
                لا توجد مواعيد متاحة في هذا اليوم، اختر يوماً آخر من الكالندر.
              </div>
              <div v-else class="times" role="group" aria-label="الأوقات المتاحة">
                <button
                  v-for="slot in timeSlots"
                  :key="slot.time || slot.val"
                  type="button"
                  class="time-slot"
                  :class="{
                    on: selectedTime === slot.val,
                    off: slot.off
                  }"
                  :disabled="slot.off"
                  :aria-pressed="selectedTime === slot.val"
                  @click="!slot.off && (selectedTime = slot.val)"
                >
                  <span class="slot-time-lbl">{{ slot.val }}</span>
                  <small v-if="!slot.off && slot.remaining > 0" class="slot-cap">متاح ({{ slot.remaining }})</small>
                  <small v-else class="slot-cap">غير متاح</small>
                </button>
              </div>
            </div>
          </div>

          <!-- Optional notes -->
          <div style="margin-top: 16px;">
            <label for="booking-notes" class="notes-label">ملاحظات إضافية أو شكوى (اختياري)</label>
            <textarea
              id="booking-notes"
              v-model="bookingNotes"
              rows="2"
              class="notes-input"
              placeholder="مثال: صوت في الفرامل الخلفية أو تغيير تيل أمامي..."
            ></textarea>
          </div>
        </div>

        <!-- Step 4: Deposit Payment (Vodafone Cash / InstaPay + Receipt Upload) -->
        <div v-if="depositRequired" class="box deposit-box">
          <div class="deposit-head">
            <h3>4. إثبات جدية الحجز</h3>
            <span class="deposit-badge">{{ depositAmountFormatted }}</span>
          </div>
          <p class="deposit-desc">
            لتأكيد جدية حجز موعدك، يرجى تحويل مبلغ <b>{{ depositAmountFormatted }}</b> عبر فودافون كاش أو إنستاباي وإرفاق صورة إيصال التحويل (يُخصم المبلغ من إجمالي فاتورة الصيانة).
          </p>

          <div class="deposit-methods">
            <RadioCard
              name="deposit-method"
              v-model="depositMethod"
              value="vodafone_cash"
              title="فودافون كاش"
              :desc="storeConfig.bookingVodafoneCashNumber || storeConfig.phone || 'تحويل محفظة إلكترونية'"
            />
            <RadioCard
              name="deposit-method"
              v-model="depositMethod"
              value="instapay"
              title="إنستاباي (InstaPay)"
              :desc="storeConfig.bookingInstapayAddress || storeConfig.bookingVodafoneCashNumber || storeConfig.phone || 'تحويل فوري إنستاباي'"
            />
          </div>

          <div v-if="activeTransferTarget" class="transfer-info-box">
            <div>
              <small>{{ depositMethod === 'vodafone_cash' ? 'رقم فودافون كاش للتحويل' : 'حساب / رقم إنستاباي للتحويل' }}</small>
              <b dir="ltr">{{ activeTransferTarget }}</b>
            </div>
            <button type="button" class="btn o sm" @click="copyTransferTarget">
              {{ copiedTarget ? 'تم النسخ ✓' : 'نسخ' }}
            </button>
          </div>

          <div class="receipt-upload-area">
            <label for="deposit-receipt-input" class="receipt-label">
              صورة إيصال التحويل (مطلوبة) *
            </label>
            <label class="upload-dropzone" :class="{ hasFile: Boolean(receiptPreviewUrl) }" for="deposit-receipt-input">
              <input
                id="deposit-receipt-input"
                type="file"
                accept="image/jpeg,image/png,image/webp"
                class="sr-only"
                @change="handleReceiptChange"
              />
              <template v-if="receiptPreviewUrl">
                <img :src="receiptPreviewUrl" alt="معاينة إيصال التحويل" class="receipt-preview" />
                <span class="upload-change-hint">اضغط لتغيير صورة الإيصال</span>
              </template>
              <template v-else>
                <span class="upload-title">اضغط لرفع صورة إيصال التحويل</span>
                <small class="upload-sub">JPG / PNG / WEBP — بحد أقصى 5 ميجابايت</small>
              </template>
            </label>
          </div>

          <!-- Admin-controlled Refund & Cancellation Disclaimer -->
          <div v-if="refundDisclaimerText" class="refund-disclaimer" role="note">
            <AppIcon name="shield" :size="18" class="disclaimer-icon" />
            <div>
              <b>سياسة الإلغاء واسترداد العربون</b>
              <p>{{ refundDisclaimerText }}</p>
            </div>
          </div>
        </div>
      </div>

      <!-- Sticky Summary -->
      <aside class="sum">
        <h3>ملخص الحجز</h3>
        <div class="dl">
          <span>الموتوسيكل</span>
          <b>{{ selectedBikeTitle }}</b>
        </div>
        <div class="dl">
          <span>الخدمة</span>
          <b>{{ selectedService?.name || '—' }}</b>
        </div>
        <div class="dl">
          <span>الميعاد</span>
          <b>{{ selectedDay.name }} {{ selectedDay.num }} {{ selectedDay.month }} · {{ selectedTime || '—' }}</b>
        </div>
        <div class="dl">
          <span>المكان</span>
          <b>جراج أبو يوسف</b>
        </div>
        <div class="dl">
          <span>التكلفة التقديرية</span>
          <b>{{ selectedService?.priceFormatted || '—' }}</b>
        </div>
        <div v-if="depositRequired" class="dl deposit-dl">
          <span>عربون جدية الحجز</span>
          <b>{{ depositAmountFormatted }}</b>
        </div>

        <div v-if="bookingError" class="submit-error">
          {{ bookingError }}
        </div>

        <button
          type="button"
          class="btn full confirm-btn"
          :disabled="isSubmitting || !selectedService || !selectedTime"
          @click="handleConfirmBooking"
        >
          {{ isSubmitting ? 'جاري إرسال الطلب...' : 'إرسال طلب الحجز' }}
        </button>

        <p class="pay-note" v-if="depositRequired">
          بعد إرسال الطلب ستظهر حالته "جاري التأكيد" حتى مراجعة إيصال التحويل واعتماد الموعد.
        </p>
        <p class="pay-note" v-else>
          بعد إرسال الطلب ستظهر حالته "جاري التأكيد" وسنتواصل معك لتأكيد الموعد.
        </p>
      </aside>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, watch, onMounted } from 'vue'
import { useRoute, RouterLink } from 'vue-router'
import { storeConfig } from '@/config/store.js'
import { useUserStore } from '@/stores/user.js'
import { api } from '@/api/index.js'
import Breadcrumbs from '@/components/common/Breadcrumbs.vue'
import FormField from '@/components/common/FormField.vue'
import RadioCard from '@/components/common/RadioCard.vue'
import AppIcon from '@/components/common/AppIcon.vue'

const route = useRoute()
const userStore = useUserStore()

const breadcrumbItems = [
  { label: 'الرئيسية', to: '/' },
  { label: 'حجز صيانة' }
]

// --- Quick Inline Auth ---
const authMode = ref('register')
const regName = ref('')
const regPhone = ref('')
const regPassword = ref('')
const loginPhone = ref('')
const loginPassword = ref('')
const authSubmitting = ref(false)
const authError = ref('')

const handleQuickRegister = async () => {
  if (authSubmitting.value) return
  authSubmitting.value = true
  authError.value = ''
  try {
    await userStore.register({
      name: regName.value.trim(),
      phone: regPhone.value.trim(),
      password: regPassword.value,
      password_confirmation: regPassword.value
    })
    await userStore.fetchUser()
    syncDefaultBikeChoice()
  } catch (err) {
    authError.value = err?.message || 'تعذر إنشاء الحساب، تأكد من البيانات وحاول تاني'
  } finally {
    authSubmitting.value = false
  }
}

const handleQuickLogin = async () => {
  if (authSubmitting.value) return
  authSubmitting.value = true
  authError.value = ''
  try {
    await userStore.login(loginPhone.value.trim(), loginPassword.value)
    await userStore.fetchUser()
    syncDefaultBikeChoice()
  } catch (err) {
    authError.value = err?.message || 'بيانات الدخول غير صحيحة'
  } finally {
    authSubmitting.value = false
  }
}

// --- Bike Selection & Quick Add Bike ---
const bikeChoice = ref('custom')
const customModel = ref('ZT350-T')
const customOtherModel = ref('')
const customOdo = ref('')

const showNewBikeForm = ref(false)
const newBikeModel = ref(storeConfig.models?.[0] || 'ZT350-T')
const newBikeCustomModel = ref('')
const newBikeYear = ref(storeConfig.years?.[0] || 2025)
const newBikePlate = ref('')
const newBikeOdo = ref('')
const savingNewBike = ref(false)
const newBikeError = ref('')

const syncDefaultBikeChoice = () => {
  if (userStore.userBikes && userStore.userBikes.length > 0) {
    if (bikeChoice.value === 'custom' && !route.query.bike) {
      bikeChoice.value = userStore.userBikes[0].id
    }
  }
}

const handleSaveNewBike = async () => {
  if (savingNewBike.value) return
  newBikeError.value = ''
  const resolvedModel = newBikeModel.value === '__other__'
    ? newBikeCustomModel.value.trim()
    : newBikeModel.value
  if (!resolvedModel) {
    newBikeError.value = 'يرجى كتابة اسم وموديل الموتوسيكل'
    return
  }
  if (!newBikePlate.value.trim()) {
    newBikeError.value = 'يرجى إدخال رقم اللوحة'
    return
  }
  savingNewBike.value = true
  try {
    const added = await userStore.addBike({
      bikeModelCode: resolvedModel,
      model: resolvedModel,
      year: Number(newBikeYear.value),
      plate: newBikePlate.value.trim(),
      odometer: Number(newBikeOdo.value || 0)
    })
    if (added?.id) {
      bikeChoice.value = added.id
    }
    showNewBikeForm.value = false
    newBikeCustomModel.value = ''
    newBikePlate.value = ''
    newBikeOdo.value = ''
  } catch (err) {
    newBikeError.value = err?.message || 'تعذر حفظ الموتوسيكل'
  } finally {
    savingNewBike.value = false
  }
}

// --- Services ---
const serviceList = ref([])
const selectedService = ref(null)
const loadingServices = ref(true)
const serviceError = ref('')

const loadServices = async () => {
  loadingServices.value = true
  serviceError.value = ''
  try {
    const list = await api.getServices()
    serviceList.value = list
    if (list.length > 0 && !selectedService.value) {
      selectedService.value = list[0]
    }
  } catch (e) {
    serviceError.value = 'تعذر تحميل قائمة الخدمات'
  } finally {
    loadingServices.value = false
  }
}

// --- Interactive Monthly Calendar & Dynamic Slots ---
const dayNamesAr = ['أحد', 'اثنين', 'ثلاثاء', 'أربعاء', 'خميس', 'جمعة', 'سبت']

const formatDayObj = (dateStr) => {
  const [y, m, d] = dateStr.split('-').map(Number)
  const dt = new Date(y, m - 1, d)
  return {
    dateString: dateStr,
    name: dayNamesAr[dt.getDay()],
    num: dt.getDate(),
    month: dt.toLocaleDateString('ar-EG-u-nu-latn', { month: 'long' }),
    off: dt.getDay() === 5
  }
}

const todayDate = new Date()
const initialMonthKey = `${todayDate.getFullYear()}-${String(todayDate.getMonth() + 1).padStart(2, '0')}`
const calendarMonth = ref(initialMonthKey)
const calendarDays = ref([])
const calendarLoading = ref(false)
const selectedDayNote = ref('')

const initialTodayStr = `${todayDate.getFullYear()}-${String(todayDate.getMonth() + 1).padStart(2, '0')}-${String(todayDate.getDate()).padStart(2, '0')}`
const selectedDay = ref(formatDayObj(initialTodayStr))

const calendarMonthLabel = computed(() => {
  const [y, m] = calendarMonth.value.split('-').map(Number)
  return new Date(y, m - 1, 1).toLocaleDateString('ar-EG-u-nu-latn', { month: 'long', year: 'numeric' })
})

const canGoPrevMonth = computed(() => calendarMonth.value > initialMonthKey)

const calendarCells = computed(() => {
  if (!calendarDays.value.length) return []
  const firstWeekday = calendarDays.value[0].weekday // 0=Sun..6=Sat
  const leadingBlanks = (firstWeekday + 1) % 7 // Sat=0, Sun=1, ..., Fri=6
  return [
    ...Array.from({ length: leadingBlanks }, () => null),
    ...calendarDays.value
  ]
})

const shiftCalendarMonth = (delta) => {
  const [y, m] = calendarMonth.value.split('-').map(Number)
  const next = new Date(y, m - 1 + delta, 1)
  const nextKey = `${next.getFullYear()}-${String(next.getMonth() + 1).padStart(2, '0')}`
  if (nextKey < initialMonthKey) return
  calendarMonth.value = nextKey
}

const selectCalendarDay = (cell) => {
  if (!cell || cell.status !== 'available') return
  selectedDay.value = formatDayObj(cell.date)
  selectedDayNote.value = cell.note || ''
}

const loadCalendarMonth = async (monthKey) => {
  calendarLoading.value = true
  try {
    const res = await api.getBookingCalendar(monthKey)
    const list = res?.days || []
    calendarDays.value = list

    // Auto-select first available day if current selectedDay isn't available in this month
    const currentMatch = list.find((d) => d.date === selectedDay.value?.dateString)
    if (!currentMatch || currentMatch.status !== 'available') {
      const firstAvail = list.find((d) => d.status === 'available')
      if (firstAvail) {
        selectedDay.value = formatDayObj(firstAvail.date)
        selectedDayNote.value = firstAvail.note || ''
      }
    } else {
      selectedDayNote.value = currentMatch.note || ''
    }
  } catch (_) {
    calendarDays.value = []
  } finally {
    calendarLoading.value = false
  }
}

watch(calendarMonth, (m) => loadCalendarMonth(m), { immediate: true })

const timeSlots = ref([])
const selectedTime = ref('')
const bookingNotes = ref('')

let slotsRequestSeq = 0
const slotsLoading = ref(false)
const slotsError = ref('')

const loadSlots = async (dateStr) => {
  if (!dateStr) return
  const currentSeq = ++slotsRequestSeq
  slotsLoading.value = true
  slotsError.value = ''

  try {
    const res = await api.getSlots(dateStr)
    if (currentSeq !== slotsRequestSeq) return

    if (res?.note !== undefined) {
      selectedDayNote.value = res.note || ''
    }

    const list = Array.isArray(res) ? res : (res?.data || [])
    if (list.length > 0) {
      timeSlots.value = list.map((s) => ({
        val: s.label || s.val || s.time,
        time: s.time,
        off: !!s.off,
        available: !!s.available,
        remaining: Math.max(0, Number(s.capacity || 0) - Number(s.booked || 0))
      }))

      const current = timeSlots.value.find((s) => s.val === selectedTime.value || s.time === selectedTime.value)
      if (!current || current.off) {
        const firstAvail = timeSlots.value.find((s) => !s.off)
        selectedTime.value = firstAvail ? firstAvail.val : ''
      }
    } else {
      timeSlots.value = []
      selectedTime.value = ''
    }
  } catch (err) {
    if (currentSeq !== slotsRequestSeq) return
    slotsError.value = 'تعذر تحميل المواعيد المتاحة'
    timeSlots.value = []
  } finally {
    if (currentSeq === slotsRequestSeq) {
      slotsLoading.value = false
    }
  }
}

watch(
  () => selectedDay.value?.dateString,
  (newDate) => {
    if (newDate) {
      loadSlots(newDate)
    }
  },
  { immediate: true }
)

// --- Deposit (Vodafone Cash / InstaPay + Receipt) ---
const depositRequired = computed(() => Boolean(storeConfig.bookingDepositEnabled) && Number(storeConfig.bookingDepositAmount || 0) > 0)
const depositAmountFormatted = computed(() => `${Number(storeConfig.bookingDepositAmount || 0).toLocaleString('en')} ج.م`)
const refundDisclaimerText = computed(() => {
  const raw = (storeConfig.bookingRefundDisclaimer || '').trim()
  const hours = Number(storeConfig.bookingCancelBeforeHours ?? 2)
  if (!raw) return ''
  return raw.replaceAll('{hours}', String(hours))
})
const depositMethod = ref('vodafone_cash')
const receiptFile = ref(null)
const receiptPreviewUrl = ref('')
const copiedTarget = ref(false)

const activeTransferTarget = computed(() => {
  if (depositMethod.value === 'instapay') {
    return storeConfig.bookingInstapayAddress || storeConfig.bookingVodafoneCashNumber || storeConfig.phone || ''
  }
  return storeConfig.bookingVodafoneCashNumber || storeConfig.phone || ''
})

const copyTransferTarget = async () => {
  if (!activeTransferTarget.value) return
  try {
    await navigator.clipboard.writeText(activeTransferTarget.value)
    copiedTarget.value = true
    setTimeout(() => { copiedTarget.value = false }, 2000)
  } catch (_) {}
}

const handleReceiptChange = (event) => {
  const file = event.target?.files?.[0]
  if (!file) return
  receiptFile.value = file
  if (receiptPreviewUrl.value) {
    URL.revokeObjectURL(receiptPreviewUrl.value)
  }
  receiptPreviewUrl.value = URL.createObjectURL(file)
}

// --- Submit Booking ---
const bookingConfirmed = ref(false)
const bookingRef = ref('')
const isSubmitting = ref(false)
const bookingError = ref('')

onMounted(async () => {
  loadServices()
  if (userStore.isAuthenticated) {
    await userStore.fetchUser()
    syncDefaultBikeChoice()
  }
  if (route.query.bike) {
    bikeChoice.value = 'custom'
    const rawBike = decodeURIComponent(route.query.bike)
    const matched = storeConfig.models.find((m) => rawBike.includes(m))
    customModel.value = matched || rawBike
  }
})

const resolvedCustomModel = computed(() => {
  if (customModel.value === '__other__') {
    return customOtherModel.value.trim()
  }
  return customModel.value
})

const selectedBikeTitle = computed(() => {
  if (bikeChoice.value !== 'custom') {
    const found = userStore.userBikes?.find((b) => b.id === bikeChoice.value)
    if (found) return `${found.model} · ${found.year}`
  }
  return resolvedCustomModel.value || 'موتوسيكل آخر'
})

const handleConfirmBooking = async () => {
  if (isSubmitting.value) return
  bookingError.value = ''

  if (bikeChoice.value === 'custom' && !resolvedCustomModel.value) {
    bookingError.value = 'يرجى كتابة اسم وموديل الموتوسيكل'
    return
  }

  if (depositRequired.value && !receiptFile.value) {
    bookingError.value = 'يرجى إرفاق صورة إيصال التحويل لإثبات جدية الحجز'
    return
  }

  isSubmitting.value = true
  try {
    let payload
    if (depositRequired.value || receiptFile.value) {
      const fd = new FormData()
      fd.append('service_id', String(selectedService.value.id))
      if (bikeChoice.value !== 'custom') {
        fd.append('user_bike_id', String(bikeChoice.value))
      } else {
        fd.append('custom_model', resolvedCustomModel.value)
        if (customOdo.value) fd.append('odometer', String(Number(customOdo.value)))
      }
      fd.append('date', selectedDay.value.dateString)
      fd.append('time', selectedTime.value)
      if (bookingNotes.value.trim()) fd.append('notes', bookingNotes.value.trim())
      if (depositMethod.value) fd.append('deposit_method', depositMethod.value)
      if (receiptFile.value) fd.append('deposit_receipt', receiptFile.value)
      payload = fd
    } else {
      payload = {
        service_id: selectedService.value.id,
        user_bike_id: bikeChoice.value !== 'custom' ? bikeChoice.value : null,
        custom_model: bikeChoice.value === 'custom' ? resolvedCustomModel.value : null,
        odometer: bikeChoice.value === 'custom' ? (customOdo.value ? Number(customOdo.value) : null) : null,
        date: selectedDay.value.dateString,
        time: selectedTime.value,
        notes: bookingNotes.value.trim() || null
      }
    }

    const createdBooking = await api.createBooking(payload)
    bookingRef.value = createdBooking.number || createdBooking.id

    if (userStore.user) {
      if (!userStore.user.bookings) {
        userStore.user.bookings = []
      }
      userStore.user.bookings.unshift(createdBooking)
    }

    bookingConfirmed.value = true
  } catch (err) {
    bookingError.value = err?.message || 'حدث خطأ أثناء إرسال الحجز، يرجى المحاولة مرة أخرى'
  } finally {
    isSubmitting.value = false
  }
}

const resetBooking = () => {
  bookingConfirmed.value = false
  bookingRef.value = ''
  bookingError.value = ''
  bookingNotes.value = ''
  receiptFile.value = null
  receiptPreviewUrl.value = ''
  loadSlots(selectedDay.value.dateString)
}
</script>

<style scoped>
.booking-page {
  padding-bottom: 48px;
}

/* Auth Gate */
.auth-gate-wrap {
  padding: 28px 0 48px;
  display: flex;
  justify-content: center;
}

.auth-gate-card {
  width: 100%;
  max-width: 480px;
  background: #ffffff;
  border: 1px solid var(--ln);
  border-radius: 18px;
  padding: 28px 24px;
}

.auth-gate-head {
  text-align: center;
  margin-bottom: 20px;
}

.step-badge {
  display: inline-block;
  font-size: 12px;
  font-weight: 700;
  background: var(--sf);
  color: var(--ink);
  padding: 4px 12px;
  border-radius: 999px;
  margin-bottom: 10px;
}

.auth-gate-head h1 {
  margin: 0 0 8px;
  font-size: 22px;
}

.auth-gate-head p {
  margin: 0;
  font-size: 14px;
  color: var(--mu);
  line-height: 1.6;
}

.auth-tabs {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 6px;
  background: var(--sf);
  padding: 4px;
  border-radius: 12px;
  margin-bottom: 18px;
}

.auth-tab {
  border: none;
  background: transparent;
  padding: 10px 12px;
  border-radius: 9px;
  font-size: 14px;
  font-weight: 600;
  color: var(--mu);
  cursor: pointer;
  transition: all 0.15s ease;
}

.auth-tab.on {
  background: #ffffff;
  color: var(--ink);
  box-shadow: 0 1px 4px rgba(0, 0, 0, 0.08);
}

.auth-form {
  display: flex;
  flex-direction: column;
  gap: 14px;
}

.lg-btn {
  height: 48px;
  font-size: 15px;
}

/* Main Booking Layout */
.book {
  display: grid;
  grid-template-columns: 1fr 370px;
  gap: 28px;
  padding-top: 16px;
  align-items: start;
}

.booking-top-bar {
  margin-bottom: 16px;
}

.page-title {
  margin: 0 0 4px;
  font-size: 26px;
  letter-spacing: -0.02em;
}

.welcome-sub {
  margin: 0;
  font-size: 14px;
  color: var(--mu);
}

.box {
  border: 1px solid var(--ln);
  border-radius: var(--radius-box);
  padding: 20px;
  margin-bottom: 16px;
  background: #ffffff;
}

.box h3 {
  margin: 0 0 14px;
  font-size: 17px;
}

.box-head-row {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 10px;
  margin-bottom: 14px;
}

.box-head-row h3 {
  margin: 0;
}

.new-bike-panel {
  background: var(--sf);
  border: 1px solid var(--ln);
  border-radius: 12px;
  padding: 16px;
  margin-bottom: 14px;
}

.new-bike-panel h4 {
  margin: 0 0 12px;
  font-size: 15px;
}

.new-bike-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 10px;
}

.fld label {
  display: block;
  font-size: 12.5px;
  color: var(--mu);
  margin-bottom: 4px;
}

.new-bike-actions {
  margin-top: 12px;
  display: flex;
  justify-content: flex-end;
}

.rad-list {
  display: flex;
  flex-direction: column;
  gap: 10px;
}

.no-bikes-hint {
  font-size: 13.5px;
  color: var(--mu);
  background: var(--sf);
  padding: 12px 14px;
  border-radius: 10px;
  margin-bottom: 10px;
}

.custom-bike-inputs {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 12px;
  margin-top: 12px;
  padding-top: 12px;
  border-top: 1px dashed var(--ln);
}

.form-select-full,
.form-input-full {
  width: 100%;
  height: 44px;
  border: 1px solid var(--ln);
  border-radius: var(--radius-btn);
  padding: 0 12px;
  font-size: 14px;
  background: #ffffff;
  color: var(--ink);
}

/* Services Grid */
.svs {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 10px;
}

.service-skeleton {
  min-height: 76px;
  border: 1px solid var(--ln);
  border-radius: var(--radius-box);
  background: var(--sf);
  opacity: 0.6;
}

/* Modern Interactive Calendar */
.date-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 10px;
  margin-bottom: 14px;
  flex-wrap: wrap;
}

.date-header h3 {
  margin: 0;
}

.cal-nav {
  display: flex;
  align-items: center;
  gap: 8px;
}

.cal-nav-btn {
  width: 32px;
  height: 32px;
  border-radius: 8px;
  border: 1px solid var(--ln);
  background: #ffffff;
  color: var(--ink);
  font-size: 18px;
  line-height: 1;
  cursor: pointer;
  display: grid;
  place-items: center;
}

.cal-nav-btn:disabled {
  opacity: 0.35;
  cursor: not-allowed;
}

.month-label {
  font-size: 14px;
  font-weight: 700;
  color: var(--ink);
  min-width: 110px;
  text-align: center;
}

.modern-cal-wrap {
  display: grid;
  grid-template-columns: 1.15fr 1fr;
  gap: 16px;
  align-items: start;
}

.cal-box {
  border: 1px solid var(--ln);
  border-radius: 14px;
  padding: 12px;
  background: var(--sf);
}

.cal-weekdays {
  display: grid;
  grid-template-columns: repeat(7, 1fr);
  gap: 4px;
  text-align: center;
  font-size: 11.5px;
  font-weight: 700;
  color: var(--mu);
  margin-bottom: 8px;
}

.cal-grid {
  display: grid;
  grid-template-columns: repeat(7, 1fr);
  gap: 5px;
}

.cal-cell-skel {
  height: 40px;
  border-radius: 10px;
  background: rgba(0, 0, 0, 0.06);
}

.cal-cell {
  height: 42px;
  border-radius: 10px;
  border: 1px solid transparent;
  background: #ffffff;
  color: var(--ink);
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 3px;
  cursor: pointer;
  transition: all 0.14s ease;
}

.cal-cell.available:hover {
  border-color: var(--ink);
  transform: translateY(-1px);
}

.cal-cell.on {
  background: var(--ink);
  color: #ffffff;
  border-color: var(--ink);
}

.cal-cell.closed,
.cal-cell.full,
.cal-cell.disabled {
  background: transparent;
  opacity: 0.4;
  cursor: not-allowed;
}

.cal-day-num {
  font-size: 13.5px;
  font-weight: 700;
  line-height: 1;
}

.cal-dot {
  display: inline-block;
  width: 6px;
  height: 6px;
  border-radius: 50%;
}

.cal-dot.green {
  background: #10b981;
}

.cal-dot.amber {
  background: #f59e0b;
}

.cal-dot.red {
  background: #ef4444;
}

.cal-cell.on .cal-dot {
  background: #ffffff;
}

.cal-legend {
  display: flex;
  justify-content: center;
  gap: 14px;
  margin-top: 10px;
  font-size: 11.5px;
  color: var(--mu);
}

.cal-legend span {
  display: inline-flex;
  align-items: center;
  gap: 5px;
}

.slots-panel {
  border: 1px solid var(--ln);
  border-radius: 14px;
  padding: 14px;
  background: #ffffff;
}

.slots-panel-head {
  display: flex;
  justify-content: space-between;
  align-items: center;
  flex-wrap: wrap;
  gap: 6px;
  margin-bottom: 12px;
  padding-bottom: 8px;
  border-bottom: 1px solid var(--ln);
  font-size: 14px;
}

.day-note-badge {
  font-size: 11.5px;
  background: #eff6ff;
  color: #1d4ed8;
  padding: 2px 8px;
  border-radius: 999px;
  font-weight: 600;
}

.slots-state {
  padding: 18px 0;
  text-align: center;
  color: var(--mu);
  font-size: 13.5px;
}

.times {
  display: grid;
  grid-template-columns: repeat(2, 1fr);
  gap: 8px;
}

.time-slot {
  border: 1px solid var(--ln);
  border-radius: 11px;
  padding: 10px 8px;
  background: #ffffff;
  color: var(--ink);
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 2px;
  cursor: pointer;
  transition: all 0.15s ease;
}

.slot-time-lbl {
  font-size: 14px;
  font-weight: 700;
}

.slot-cap {
  font-size: 11px;
  color: var(--mu);
}

.time-slot.on {
  background: var(--ink);
  border-color: var(--ink);
  color: #ffffff;
}

.time-slot.on .slot-cap {
  color: rgba(255, 255, 255, 0.8);
}

.time-slot.off {
  opacity: 0.4;
  cursor: not-allowed;
  background: var(--sf);
  text-decoration: line-through;
}

.notes-label {
  display: block;
  font-size: 13px;
  color: var(--mu);
  margin-bottom: 6px;
}

.notes-input {
  width: 100%;
  border: 1px solid var(--ln);
  border-radius: 10px;
  padding: 10px 12px;
  font-size: 14px;
  font-family: inherit;
  resize: vertical;
}

/* Deposit Section */
.deposit-box {
  border-color: var(--ink);
}

.deposit-head {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 8px;
}

.deposit-head h3 {
  margin: 0;
}

.deposit-badge {
  background: var(--ink);
  color: #ffffff;
  padding: 4px 12px;
  border-radius: 999px;
  font-size: 13px;
  font-weight: 700;
}

.deposit-desc {
  margin: 0 0 14px;
  font-size: 13.5px;
  color: var(--mu);
  line-height: 1.6;
}

.deposit-methods {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 10px;
  margin-bottom: 12px;
}

.transfer-info-box {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 12px;
  background: var(--sf);
  border: 1px solid var(--ln);
  border-radius: 12px;
  padding: 12px 14px;
  margin-bottom: 14px;
}

.transfer-info-box small {
  display: block;
  font-size: 12px;
  color: var(--mu);
}

.transfer-info-box b {
  font-size: 16px;
  letter-spacing: 0.02em;
}

.receipt-label {
  display: block;
  font-size: 13px;
  font-weight: 600;
  margin-bottom: 8px;
}

.upload-dropzone {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 6px;
  border: 1.5px dashed var(--ln);
  border-radius: 12px;
  padding: 20px 14px;
  cursor: pointer;
  background: var(--sf);
  text-align: center;
  transition: border-color 0.15s ease;
}

.upload-dropzone:hover {
  border-color: var(--ink);
}

.upload-title {
  font-size: 14px;
  font-weight: 700;
}

.upload-sub {
  font-size: 12px;
  color: var(--mu);
}

.receipt-preview {
  max-height: 180px;
  max-width: 100%;
  border-radius: 8px;
  object-fit: contain;
}

.upload-change-hint {
  font-size: 12px;
  color: var(--mu);
  text-decoration: underline;
}

.refund-disclaimer {
  display: flex;
  align-items: flex-start;
  gap: 10px;
  margin-top: 14px;
  padding: 12px 14px;
  border-radius: 12px;
  background: #fffbeb;
  border: 1px solid #fde68a;
  color: #78350f;
  font-size: 13px;
  line-height: 1.6;
}

.refund-disclaimer b {
  display: block;
  margin-bottom: 2px;
  font-size: 13.5px;
}

.refund-disclaimer p {
  margin: 0;
}

.disclaimer-icon {
  flex: none;
  margin-top: 2px;
  color: #b45309;
}

.sr-only {
  position: absolute;
  width: 1px;
  height: 1px;
  padding: 0;
  margin: -1px;
  overflow: hidden;
  clip: rect(0, 0, 0, 0);
  border: 0;
}

/* Summary */
.sum {
  border: 1px solid var(--ln);
  border-radius: var(--radius-box);
  padding: 22px;
  background: #ffffff;
  position: sticky;
  top: 90px;
}

.sum h3 {
  margin: 0 0 14px;
  font-size: 18px;
}

.dl {
  display: flex;
  justify-content: space-between;
  gap: 10px;
  padding: 9px 0;
  border-bottom: 1px solid var(--ln);
  font-size: 14px;
}

.dl span {
  color: var(--mu);
}

.deposit-dl {
  color: var(--ink);
  font-weight: 700;
}

.confirm-btn {
  margin-top: 16px;
  height: 48px;
  font-size: 15px;
}

.submit-error {
  margin-top: 12px;
  padding: 10px 12px;
  border-radius: 10px;
  background: #fef2f2;
  color: #b91c1c;
  font-size: 13px;
}

.pay-note {
  margin: 12px 0 0;
  font-size: 12.5px;
  color: var(--mu);
  line-height: 1.5;
}

/* Confirmation Card */
.confirmed-wrap {
  padding: 36px 0 60px;
  display: flex;
  justify-content: center;
}

.confirmed-card {
  max-width: 520px;
  width: 100%;
  text-align: center;
  border: 1px solid var(--ln);
  border-radius: 18px;
  padding: 34px 26px;
  background: #ffffff;
}

.ok-icon-circle {
  width: 68px;
  height: 68px;
  border-radius: 50%;
  background: var(--ink);
  color: #ffffff;
  display: grid;
  place-items: center;
  margin: 0 auto 14px;
}

.pending-pill {
  display: inline-block;
  font-size: 13px;
  font-weight: 700;
  background: #fef3c7;
  color: #92400e;
  padding: 4px 14px;
  border-radius: 999px;
  margin-bottom: 10px;
}

.confirmed-card h2 {
  margin: 0 0 8px;
  font-size: 22px;
}

.ref-text {
  margin: 0 0 12px;
  font-size: 15px;
}

.desc {
  margin: 0 0 22px;
  font-size: 14.5px;
  color: var(--mu);
  line-height: 1.7;
}

.confirmed-actions {
  display: flex;
  gap: 10px;
  justify-content: center;
  flex-wrap: wrap;
}

/* Mobile Responsive App-Like UX */
@media (max-width: 900px) {
  .book {
    grid-template-columns: 1fr;
    gap: 16px;
  }

  .sum {
    position: static;
  }
}

@media (max-width: 640px) {
  .box {
    padding: 16px;
  }

  .svs,
  .deposit-methods,
  .new-bike-grid,
  .custom-bike-inputs,
  .modern-cal-wrap {
    grid-template-columns: 1fr;
  }

  .times {
    grid-template-columns: repeat(2, 1fr);
  }

  .page-title {
    font-size: 22px;
  }
}
</style>
