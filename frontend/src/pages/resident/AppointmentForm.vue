<template>
  <div class="p-4 sm:p-6 max-w-xl mx-auto space-y-5">

    <!-- Header -->
    <div class="flex items-center gap-3">
      <button @click="router.back()" class="p-2 rounded-lg hover:bg-primary-light transition-colors">
        <ArrowLeftIcon class="w-4 h-4 text-primary-dark" />
      </button>
      <div>
        <h1 class="text-xl font-semibold text-primary-dark">Book an Appointment</h1>
        <p class="text-sm text-gray-500 mt-0.5">Send your details so barangay staff can prepare your document or review your request. The system will assign the next available date and time. Wait for staff approval before visiting.</p>
        <p class="text-sm text-gray-500 mt-1">Appointments are scheduled daily from 8:00 AM to 5:00 PM Philippine time. The office is closed on holidays.</p>
      </div>
    </div>

    <form class="card rounded-2xl p-5 space-y-4" @submit.prevent="handleSubmit">

      <!-- API error -->
      <div v-if="apiError" class="flex items-center gap-2 bg-red-50 border border-red-200 rounded-xl px-4 py-3">
        <ExclamationCircleIcon class="w-4 h-4 text-red-500 flex-shrink-0" />
        <p class="text-sm text-red-700">{{ apiError }}</p>
      </div>

      <!-- Purpose -->
      <div>
        <label for="appointment-purpose" class="block text-sm font-medium text-gray-600 mb-1">
          Purpose <span class="text-red-400">*</span>
        </label>
        <select
          id="appointment-purpose"
          v-model="form.purpose"
          required
          @change="file = null"
          class="w-full border border-gray-200 rounded-xl px-3 py-2.5 text-sm text-gray-700 focus:outline-none focus:ring-2 focus:ring-primary"
        >
          <option value="" disabled>Select a purpose</option>
          <optgroup v-for="(group, label) in purposeGroups" :key="label" :label="label">
            <option v-for="purpose in Object.keys(group)" :key="purpose" :value="purpose">
              {{ purposeLabels[purpose] ?? purpose }}
            </option>
          </optgroup>
        </select>
      </div>

      <section
        v-if="checklist.length"
        aria-labelledby="appointment-checklist"
        class="rounded-xl border border-primary-200 bg-primary-50 px-4 py-3"
      >
        <h2 id="appointment-checklist" class="text-sm font-semibold text-primary-dark">What to prepare</h2>
        <ul :lang="checklistLanguage" class="mt-2 list-disc space-y-1.5 pl-5 text-sm text-gray-700 marker:text-primary">
          <li v-for="item in checklist" :key="item">{{ item }}</li>
          <li v-if="form.purpose === 'Certificate of Indigency'">
            Supporting documents depende sa paggagamitan:
            <ul class="mt-1 list-disc space-y-1 pl-5 marker:text-primary">
              <li v-for="item in indigencySupportingDocuments" :key="item">{{ item }}</li>
            </ul>
          </li>
        </ul>
      </section>

      <a
        v-if="template?.url"
        :href="template.url"
        :download="template.filename"
        class="btn btn-secondary px-4 py-2.5 text-sm"
      >
        Download Barangay ID Form (PDF)
      </a>

      <fieldset v-if="template" class="grid gap-2 sm:grid-cols-2">
        <legend class="mb-2 text-sm font-medium text-gray-700">How would you like to fill in your request?</legend>
        <label class="flex items-center gap-2 rounded-xl border border-gray-200 p-3 text-sm">
          <input v-model="form.method" type="radio" name="appointment-method" value="online" @change="file = null">
          Fill Out Online
        </label>
        <label class="flex items-center gap-2 rounded-xl border border-gray-200 p-3 text-sm">
          <input v-model="form.method" type="radio" name="appointment-method" value="upload">
          Upload Completed Document
        </label>
      </fieldset>

      <div v-if="uploadMode" class="space-y-3 border-t border-gray-200 pt-4">
        <p v-if="template.url" class="text-sm text-gray-600">Fill in the downloaded PDF, save your changes, and attach the completed file before booking.</p>
        <p v-else class="text-sm text-gray-600">Download the editable document, fill in your information in Word, and attach the saved file before booking.</p>
        <AppButton v-if="!template.url" type="button" variant="outline" @click="downloadTemplate">
          Download Editable Document
        </AppButton>
        <div>
          <label for="appointment-document" class="block text-sm font-medium text-gray-700 mb-1">
            Completed document <span class="text-red-400">*</span>
          </label>
          <input
            :key="form.purpose"
            id="appointment-document"
            type="file"
            :accept="acceptedDocumentExtensions.join(',')"
            required
            aria-describedby="appointment-document-help"
            class="w-full text-sm"
            @change="file = $event.target.files[0] ?? null"
          >
          <p id="appointment-document-help" class="text-xs text-gray-500 mt-1">{{ acceptedDocumentFormats }}, up to 2 MB</p>
        </div>
      </div>

      <fieldset v-if="fields.length && !uploadMode" class="space-y-3 border-t border-gray-200 pt-3">
        <legend class="pr-2 text-sm font-medium text-gray-700">Applicant information</legend>
        <AppInput
          v-for="field in fields"
          :key="fieldKey(form.purpose, field)"
          v-model="form[fieldKey(form.purpose, field)]"
          :label="field.label"
          :type="field.type"
          :required="!field.optional"
          :maxlength="255"
          :min="field.type === 'number' ? 0 : undefined"
          :error="fieldErrors[fieldKey(form.purpose, field)]"
        />
        <p v-if="form.purpose === 'Barangay Clearance'" class="text-sm text-gray-500">
          Barangay staff will handle the signature and thumbmark during your visit.
        </p>
      </fieldset>

      <div v-if="form.purpose">
        <label for="appointment-details" class="block text-sm font-medium text-gray-600 mb-1">
          {{ template ? 'Additional notes (optional)' : 'Request details' }}
          <span v-if="!template" class="text-red-400">*</span>
        </label>
        <p v-if="requestPrompts[form.purpose]" id="appointment-details-help" class="text-sm text-gray-500 mb-2">
          {{ requestPrompts[form.purpose] }}
        </p>
        <textarea
          id="appointment-details"
          v-model="form.notes"
          rows="4"
          :required="!template"
          :aria-invalid="Boolean(notesError)"
          :aria-describedby="requestPrompts[form.purpose] ? 'appointment-details-help' : undefined"
          class="w-full border border-gray-200 rounded-xl px-3 py-2.5 text-sm text-gray-700 focus:outline-none focus:ring-2 focus:ring-primary resize-none"
        />
        <p v-if="notesError" class="text-xs text-red-500 mt-1">{{ notesError }}</p>
      </div>

      <fieldset class="space-y-3 border-t border-gray-200 pt-3">
        <legend class="pr-2 text-sm font-medium text-gray-700">Identification uploads for online booking</legend>
        <div v-for="requirement in identityRequirements" :key="requirement.name">
          <label :for="requirement.name" class="block text-sm font-medium text-gray-700 mb-1">
            {{ requirement.label }} <span class="text-red-400">*</span>
          </label>
          <input
            :id="requirement.name"
            :name="requirement.name"
            type="file"
            :accept="requirement.extensions.join(',')"
            required
            :aria-invalid="Boolean(identityErrors[requirement.name])"
            :aria-describedby="requirement.name + '-help' + (identityErrors[requirement.name] ? ' ' + requirement.name + '-error' : '')"
            class="w-full text-sm"
            @change="selectIdentityFile(requirement.name, $event)"
          >
          <p :id="requirement.name + '-help'" class="mt-1 text-xs text-gray-500">{{ requirement.help }}</p>
          <p v-if="identityErrors[requirement.name]" :id="requirement.name + '-error'" class="mt-1 text-xs text-red-500" role="alert">
            {{ identityErrors[requirement.name] }}
          </p>
        </div>
      </fieldset>

      <AppButton
        type="submit"
        variant="primary"
        class="w-full"
        :loading="loading"
      >
        <CalendarDaysIcon class="w-4 h-4" />
        Submit Appointment
      </AppButton>

    </form>
  </div>
</template>

<script setup>
import { computed, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { useToast } from 'vue-toastification'
import {
  ArrowLeftIcon,
  ExclamationCircleIcon,
  CalendarDaysIcon,
} from '@heroicons/vue/24/outline'
import api from '@/services/api'
import { formatDate } from '@/utils/formatters'
import AppButton from '@/components/common/AppButton.vue'
import AppInput from '@/components/common/AppInput.vue'
import { appointmentTemplate, downloadAppointmentFile } from '@/utils/appointmentDocument'
import { useFormDraft } from '@/composables/useFormDraft'

const router = useRouter()
const toast  = useToast()

const loading  = ref(false)
const apiError = ref('')

const requestPrompts = {
  'Barangay ID Renewal': 'If any information on your current Barangay ID needs to change, describe it here.',
  'Complaint Filing': 'Briefly describe the complaint, including when and where the incident happened.',
  'Others': 'Specify the document or service you need and include the details staff need to prepare for your visit.',
}

const fullName = { label: 'Full name' }
const address = { label: 'Complete residential address' }
const documentUse = { label: 'Purpose of the document' }
const requestedBy = { label: 'Requested by' }

const barangayIdFields = [
  { label: 'Given name' },
  { label: 'Middle name', optional: true },
  { label: 'Last name' },
  { label: 'Civil status' },
  { label: 'Age', type: 'number' },
  { label: 'Address' },
  { label: 'Birth date', type: 'date' },
  { label: 'Birthplace' },
]

const documentFields = {
  'Barangay ID Application': barangayIdFields,
  'Barangay ID Renewal': barangayIdFields,
  'Certificate of Indigency': [fullName, address, documentUse],
  'Certificate of Residency': [fullName, address, documentUse],
  'Barangay Clearance': [
    { label: 'First name' },
    { label: 'Middle name', optional: true },
    { label: 'Surname' },
    { label: 'Age', type: 'number' },
    { label: 'Birth date', type: 'date' },
    { label: 'Place of birth' },
    address,
    { label: 'Community tax certificate number', optional: true },
    { label: 'Community tax certificate place of issue', optional: true },
    { label: 'Community tax certificate date of issue', type: 'date', optional: true },
    documentUse,
  ],
  'Certificate of Good Moral Character': [
    fullName,
    { label: 'Civil status' },
    address,
    requestedBy,
    documentUse,
  ],
  'Certification for Business Closure': [
    { label: 'Business name' },
    { label: 'Owner’s full name' },
    { label: 'Business address' },
    { label: 'Month and year of closure', type: 'month' },
  ],
  'Certificate of Low Income': [fullName, address, requestedBy],
  'Business Permit': [
    { label: 'Pangalan (Full name)' },
    { label: 'Hanapbuhay (Business or livelihood)' },
    { label: 'Lugar (Business location)' },
    { label: 'Uri (Business class)' },
  ],
}

const indigencySupportingDocuments = [
  'Medical Assistance: Medical Abstract o Certificate, reseta, o hospital bill.',
  'Burial Assistance: Death Certificate.',
  'Educational Assistance o Scholarship: School Enrollment Form o Assessment Form.',
]

const purposeLabels = {
  'Barangay ID Application': 'Barangay ID Application (Bago)',
  'Business Permit': 'Barangay Clearance for Business Permit (Bago o Renewal)',
  'Barangay Clearance': 'Barangay Clearance (General, Employment, Loan, Police Clearance)',
}

const purposeGroups = {
  'IDs & Residency Certificates': {
    'Barangay ID Application': [
      'Valid government ID na may nakalagay na kasalukuyang address sa barangay.',
      'Proof of residency o billing, gaya ng Meralco, Manila Water, o internet bill na nakapangalan sa aplikante, magulang, o asawa.',
      'Authorization letter at valid ID ng may-ari ng bahay o ng taong nakapangalan sa bill kung nakikitira o nangungupahan.',
      '1×1 o 2×2 ID picture kung walang onsite na pagkuha ng litrato.',
      'Application form na sinagutan sa barangay o online.',
    ],
    'Barangay ID Renewal': [
      'Lumang Barangay ID na isusuko o ipapakita para sa beripikasyon.',
      'Proof of billing kung lumipat ng tirahan sa loob ng barangay.',
      'Affidavit of Loss kung nawala ang lumang ID at magpapa-renew o magpapakuha ng kapalit.',
    ],
    'Certificate of Residency': [
      'Valid ID na may address sa barangay.',
      'Proof of billing, gaya ng bill sa kuryente o tubig, o barangay census record.',
      'Landlord Certification o Contract of Lease kung nangungupahan at wala pang ID o bill na nakapangalan sa aplikante. Karaniwang kailangan na nakatira na sa barangay nang hindi bababa sa anim na buwan.',
    ],
  },
  'Indigency, Low Income & Good Moral Character': {
    'Certificate of Indigency': [
      'Valid ID at proof of residency.',
      'Social Case Study Report o patunay ng kawalan ng sapat na kita. Maaaring mag-interview ang Barangay Social Worker o BHW.',
    ],
    'Certificate of Low Income': [
      'Valid ID at proof of residency.',
      'Patunay ng kita, gaya ng payslip o Certificate of Employment na may nakasaad na sahod. Kung walang pormal na trabaho, maghanda ng Affidavit of Low Income o Affidavit of No Income.',
      'Layunin ng pagkuha, gaya ng requirement para sa scholarship, DSWD, o PAO.',
    ],
    'Certificate of Good Moral Character': [
      'A valid ID and proof of residency.',
      'If requested, the purpose of the certificate, such as employment, a scholarship, or a school requirement.',
    ],
  },
  'Business-Related Requests': {
    'Business Permit': [
      'DTI Registration para sa sole proprietorship o SEC Registration para sa corporation o partnership.',
      'Contract of Lease kung inuupahan ang puwesto. Kung sariling pag-aari, Transfer Certificate of Title (TCT) o Tax Declaration.',
      'Valid ID ng may-ari ng negosyo.',
      'Lumang Barangay Business Clearance at Mayor’s Permit kung renewal.',
      'Sketch o location map ng negosyo para sa ocular inspection ng barangay.',
    ],
    'Certification for Business Closure': [
      'Letter of Request para sa pagsasara ng negosyo na nagsasaad kung kailan huminto ang operasyon.',
      'Orihinal na huling Barangay Business Clearance.',
      'Huling Mayor’s Permit o Business Permit.',
      'Affidavit of Closure kung hihingin ng barangay, halimbawa kung matagal nang nagsara bago nai-report.',
      'Valid ID ng may-ari ng negosyo.',
    ],
  },
  'General Clearance, Complaints & Other Purposes': {
    'Barangay Clearance': [
      'Valid ID, o Birth Certificate o School ID para sa first-time job seekers.',
      'Proof of residency.',
      'Oath of Undertaking kung gagamitin ang clearance sa ilalim ng First Time Jobseekers Assistance Act para libre ang bayad.',
      '2×2 ID picture kung walang onsite camera ang barangay.',
    ],
    'Complaint Filing': [
      'Valid ID ng nagrereklamo (complainant).',
      'Buong pangalan at eksaktong address ng inirereklamo (respondent). Dapat ay residente o nasa loob ng hurisdiksyon ng barangay.',
      'Nakasulat na salaysay ng reklamo na naglalahad kung ano ang nangyari, kailan ito nangyari, at saan ito naganap.',
      'Mga ebidensya o dokumento, gaya ng kontrata, resibo, larawan, medical certificate kung may pisikal na pananakit, o listahan ng mga testigo.',
    ],
    'Others': [
      'Requirements depend on the document or service you specify in Request details.',
    ],
  },
}

const checklistsByPurpose = Object.assign({}, ...Object.values(purposeGroups))
const purposes = Object.keys(checklistsByPurpose)

function fieldKey(purpose, field) {
  return purpose + '/' + field.label
}

const documentDefaults = Object.fromEntries(
  Object.entries(documentFields).flatMap(([purpose, fields]) =>
    fields.map(field => [fieldKey(purpose, field), ''])
  )
)
const { form, clearDraft } = useFormDraft('appointment', {
  purpose: '',
  notes: '',
  method: 'online',
  ...documentDefaults,
})
const checklist = computed(() => checklistsByPurpose[form.purpose] ?? [])
const checklistLanguage = computed(() => ['Certificate of Good Moral Character', 'Others'].includes(form.purpose) ? 'en' : 'fil')
const fields = computed(() => documentFields[form.purpose] ?? [])
const fieldErrors = ref({})
const template = computed(() => appointmentTemplate(form.purpose))
const uploadMode = computed(() => Boolean(template.value && form.method === 'upload'))
const acceptedDocumentExtensions = computed(() => template.value?.url ? ['.pdf', '.rtf', '.docx'] : ['.rtf', '.docx'])
const acceptedDocumentFormats = computed(() => template.value?.url ? 'PDF, RTF, or DOCX' : 'RTF or DOCX')
const file = ref(null)
const notesError = ref('')
const identityFiles = reactive({})
const identityErrors = ref({})
const identityRequirements = [
  {
    name: 'id_photo',
    label: '1×1 ID photo',
    extensions: ['.jpg', '.jpeg', '.png'],
    help: 'Upload a square JPG or PNG photo, up to 2 MB.',
  },
  {
    name: 'valid_id',
    label: 'Valid ID',
    extensions: ['.jpg', '.jpeg', '.png', '.pdf'],
    help: 'Accepted IDs include National ID, PhilHealth ID, and Driver’s License. Upload a clear JPG, PNG, or PDF up to 2 MB.',
  },
]

function selectIdentityFile(name, event) {
  identityFiles[name] = event.target.files[0] ?? null
  delete identityErrors.value[name]
}

function downloadTemplate() {
  const { filename, contents } = template.value
  downloadAppointmentFile(new Blob([contents], { type: 'application/rtf' }), filename)
}

async function handleSubmit() {
  if (loading.value || !purposes.includes(form.purpose)) return

  apiError.value = ''
  notesError.value = ''
  identityErrors.value = {}
  const uploading = uploadMode.value
  let notes = form.notes.trim()
  const payload = new FormData()

  if (uploading) {
    const attachment = file.value
    const filename = attachment?.name.toLowerCase() ?? ''
    if (!attachment || attachment.size > 2 * 1024 * 1024 ||
        !acceptedDocumentExtensions.value.some(extension => filename.endsWith(extension))) {
      apiError.value = 'Attach a completed ' + acceptedDocumentFormats.value + ' file up to 2 MB.'
      return
    }
    payload.append('document', attachment)
  } else if (fields.value.length) {
    const errors = {}
    const details = []
    for (const field of fields.value) {
      const key = fieldKey(form.purpose, field)
      const value = form[key].trim()
      if (value) details.push(field.label + ': ' + value)
      else if (!field.optional) errors[key] = 'This field is required.'
    }
    fieldErrors.value = errors
    if (Object.keys(errors).length) return
    if (notes) details.push('Additional notes: ' + notes)
    notes = details.join('\n')
  } else if (!notes) {
    notesError.value = 'Enter the details for your request.'
    return
  }

  for (const { name, label, extensions, help } of identityRequirements) {
    const attachment = identityFiles[name]
    if (!attachment) {
      identityErrors.value[name] = label + ' is required.'
    } else if (attachment.size > 2 * 1024 * 1024 ||
      !extensions.some(extension => attachment.name.toLowerCase().endsWith(extension))) {
      identityErrors.value[name] = help
    } else {
      payload.append(name, attachment)
    }
  }
  if (Object.keys(identityErrors.value).length) return

  payload.append('purpose', form.purpose)
  payload.append('notes', notes)
  loading.value = true
  try {
    const endpoint = uploading ? '/appointments/with-document' : '/appointments'
    const { data } = await api.post(endpoint, payload, {
      headers: { 'Content-Type': 'multipart/form-data' },
    })
    clearDraft()
    const { date, time } = data.appointment
    if (uploading && !data.document_attached) {
      toast.warning('Your appointment was booked, but the file was not attached. Contact the barangay office before visiting.')
    } else {
      toast.success('Scheduled for ' + formatDate(date) + ' at ' + time + '. Wait for staff approval before visiting.')
    }
    router.push({ name: 'resident-appointments' })
  } catch (err) {
    const errors = err.response?.data?.errors
    for (const { name } of identityRequirements) {
      if (errors?.[name]?.[0]) identityErrors.value[name] = errors[name][0]
    }
    if (Object.keys(identityErrors.value).length && !errors?.document) return
    apiError.value = uploading && [404, 405].includes(err.response?.status)
      ? 'Document booking is temporarily unavailable. Please try again shortly.'
      : errors?.document?.[0] || err.response?.data?.message || 'Failed to book. Please try again.'
  } finally {
    loading.value = false
  }
}
</script>
