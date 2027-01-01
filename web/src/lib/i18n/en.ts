/**
 * Every string the interface shows, in English (SL-512).
 *
 * This file is the catalogue: a translator reads it top to bottom and needs no access to the
 * code. That is why entries are grouped by where a person meets them rather than by which
 * component happens to render them, and why anything ambiguous out of context carries a comment.
 *
 * Entries that need a value are functions rather than templates with {placeholders}. There is no
 * parser to learn, TypeScript checks that every caller passes what the string needs, and a
 * language with harder rules than English can express them directly: Arabic has six plural forms
 * and no two-branch template survives that, whereas a function written by whoever translates the
 * file can simply say what Arabic does.
 *
 * What is deliberately NOT here: the seven nouns an academy chooses for itself (learner,
 * guardian, batch, course, session, assessment, period). Those come from the terminology API, and
 * a translation must not overrule an academy's own word — an academy that calls them "Students"
 * and reads the interface in Arabic still calls them whatever it set. Strings that need one are
 * written with a placeholder, never with the English noun baked in.
 */

export const en = {
  nav: {
    label: "Main",
    home: "Home",
    reports: "Reports",
    team: "Team",
    academy: "Academy",
    billing: "Billing",
    usage: "Usage",
    settings: "Settings",
    openMenu: "Open menu",
    closeMenu: "Close menu",
    signOut: "Sign out",
  },
  common: {
    export: "Export",
    import: "Import",
    open: "Open",
    previous: "Previous",
    next: "Next",
    pages: "Pages",
    columns: "Columns",
    columnsToShow: "Columns to show",
    status: "Status",
    location: "Location",
    clock: "Clock",
    runs: "Runs",
    // Word order is part of the string, not something to assemble from parts: "New class" is
    // two words in this order in English and is not in Turkish, Japanese or Arabic. The noun
    // comes from the terminology API, so it is the academy's own word however it is arranged.
    addThing: (noun: string) => `Add ${noun}`,
    newThing: (noun: string) => `New ${noun}`,
    searchThing: (noun: string) => `Search ${noun}`,
    searchByNameOrNumber: "Search by name or number",
  },

  batches: {
    blurb: "Each one runs on its own clock: its location's, unless one was set on it directly.",
  },

  reports: {
    title: "Reports",
    showAll: "Show all",
    columnReport: "Report",
    columnGenerated: "Generated",
    columnDelivery: "Delivery",
  },

  team: {
    title: "Team",
    blurb: "Invite colleagues. An invitation grants nothing until it is accepted.",
    columnEmail: "Email",
    columnRole: "Role",
    columnExpires: "Expires",
    inviteTitle: "Invite someone",
    inviteBlurb: "They get an email with a link to set a password. The link works for 7 days.",
  },

  billing: {
    title: "Billing",
    blurb: "How you pay, and for what. Nothing here needs an email to us.",
    billedFor: "What you are billed for",
    usageAndInvoices: "Usage and invoices",
    plan: "Plan",
    paymentMethod: "Payment method",
    cannotCollect: "The next invoice cannot be collected",
    cannotCollectHelp: "Add a card that has not expired, or switch to invoicing.",
    closing: "Closing your academy",
    cancelSubscription: "Cancel your subscription",
    thisPeriod: "This period",
    whatCounts: "What counts",
    counted: "Counted",
    notCounted: "Not counted",
    invoices: "Invoices",
  },

  cancel: {
    title: "Cancel your subscription",
    blurb: "What happens, and when. Read this before you decide — the last step cannot be undone.",
    alreadyAsked: "You have already asked to cancel",
    whatHappens: "What happens to your data",
    takingData: "Taking your data with you",
    goBack: "Go back without cancelling",
  },

  organisation: {
    title: "Your academy",
    blurb: "The name, colours and logo that appear on reports, and the locations you teach at.",
    locationAdded: "Location added. Classes can now be scheduled at it.",
    yourDetails: "Your details",
    logo: "Logo",
    logoBlurb: "Shown beside your name on every report.",
    locations: "Locations",
    columnTimeAndWeek: "Time and week",
    archiving: "Archiving…",
    addLocation: "Add a location",
    archived: "Archived",
    locationBlurb:
      "Changing the timezone or week here affects classes scheduled from now on, not ones already on the calendar.",
    daysClosed: "Days closed",
    nothingClosed: "Nothing closed ahead.",
    removing: "Removing…",
  },

  settings: {
    title: "Settings",
    blurb: "What things are called, and the defaults your academy starts from.",
    wording: "Wording",
    presets: "Presets",
    inUse: "In use",
    applying: "Applying…",
    reportsTitle: "What reports contain",
    reportTemplates: "Report templates",
    behaviourTitle: "How the academy behaves",
    behaviourLink: "Settings and their origin",
    listsTitle: "Your lists",
    gettingStarted: "Getting started",
    listsBlurb: "The small lists the rest of the product chooses from. A preset filled them in; these are yours to change.",
    behaviourBlurb:
      "Each of these says what the product does when nobody says otherwise, and where that answer came from.",
    reportsBlurb:
      "Which sections a report carries, and which reports each template answers for. Reports already sent keep the sections they were sent with.",
    templateDefault: "Default",
    templateAnswersNothing: "Answers for nothing",
    changeTemplate: "Change this template",
    anotherTemplate: "Another template",
  },

  forms: {
    email: "Email",
    workEmail: "Work email",
    password: "Password",
    signInCode: "Sign-in code",
    nameOptional: "Name (optional)",
    role: "Role",
    rolesOffered: "Only roles you hold every permission of are offered.",
    mainGuardian: (noun: string) => `Main ${noun}`,
    sharedName: "Two people can share a name. If this is someone new, add them anyway.",
  },

  batchDetail: {
    gradeBook: "Grade book",
    notes: "Notes",
    created: (sessions: string) => `Created. Now give it a timetable and teachers, then generate its ${sessions}.`,
    columnWhen: "When",
    columnType: "Type",
    columnRegister: "Register",
    previousPeriod: (noun: string) => `Previous ${noun}`,
    nextPeriod: (noun: string) => `Next ${noun}`,
    backToBatch: (noun: string) => `Back to ${noun}`,
    statReady: "Ready",
    statWithGaps: "With gaps",
    statNobody: "Nobody to send to",
    columnReadyQ: "Ready?",
    columnRecipients: "Recipients",
    badgeReady: "Ready",
    nobodyToSend: (guardian: string) => `Nobody: add a ${guardian} who receives reports`,
    generate: "Generate",
    addAssessment: (noun: string) => `Add an ${noun}`,
  },

  course: {
    brand: "Brand",
    name: "Name",
    code: "Code",
    codeHelp: "Letters, digits and dashes. Shown on reports and exports.",
    audience: "Who it is for",
    audienceUnset: "Not specified",
    audienceKids: "Children",
    audienceTeens: "Teenagers",
    audienceAdults: "Adults",
    audienceCorporate: "Corporate",
    reportsCover: "Reports cover",
    weeksPerBlock: "Weeks per block",
    descriptionOptional: "Description (optional)",
  },

  batchForm: {
    locationHint: "Its timezone becomes the class's clock.",
    starts: "Starts",
    endsOptional: "Ends (optional)",
    placesOptional: "Places (optional)",
    taught: "Taught",
    inPerson: "In person",
    online: "Online",
    hybrid: "Hybrid",
  },

  locationForm: {
    shortCode: "Short code",
    nameHelp: "What your staff call it: \u201cLakeside\u201d, \u201cHead office\u201d, \u201cOnline\u201d.",
    timezone: "Timezone",
    weekStarts: "The week starts on",
    weekend: "Weekend",
    weekendHelp: "Timetables skip these days. At most three.",
    phoneOptional: "Phone (optional)",
    emailOptional: "Email (optional)",
  },

  brandForm: {
    nameOnReports: "Name on reports",
    shortCode: "Short code",
    codeHelp: "Appears on report numbers and exports.",
    reportsComeFrom: "Reports come from",
    replyTo: "Reply-to address",
    replyHelp: (guardian: string) => `Where a ${guardian}\u2019s reply goes.`,
    colours: "Colours",
    saveFirst: "Save your details first, then add a logo.",
    noLogo: "No logo yet. Reports show your name instead.",
  },

  signUp: {
    checkEmail: "Check your email.",
    notThere: "Not there after a few minutes? Check spam, or fill in the form again for a new link.",
    // One sentence rather than text either side of the address: a translator controls where the
    // address falls, which splitting it around a <span> would not allow. The address loses its
    // bold as a result, which is the smaller loss.
    sentTo: (email: string) =>
      `We sent a link to ${email}. Use it to create your account. Nothing is set up until you do, and the link works once.`,
    yourName: "Your name",
    academyName: "Academy name",
    kindOfAcademy: "Kind of academy",
    startingPoint: "Starting point",
    country: "Country",
    passwordHint: "At least 12 characters. A short phrase works well.",
    chooseCountryFirst: "Choose a country first",
    confirmFirst: "We will email a link to confirm your address first.",
  },

  importWizard: {
    chooseFile: "Choose a file",
    spreadsheet: "Spreadsheet",
    nothingAdded: "Nothing is added until you confirm the next step.",
    seeLearners: (noun: string) => `See ${noun}`,
    downloadBlocked: "Download blocked rows",
    blockedRows: "Blocked rows",
    columnProblems: "Problems",
    possiblyOnFile: "Possibly already on file",
    leftOutUnless: "Left out unless you choose to include them below.",
    columnExisting: "Existing",
    pageTitle: (noun: string) => `Import ${noun}`,
    pageBlurb: (learners: string, guardian: string) =>
      `${learners} and their main ${guardian} from a spreadsheet: checked first, then added in one go.`,
  },

  learnerDetail: {
    classes: "Classes",
    notEnrolled: (noun: string) => `Not enrolled in any ${noun} yet.`,
    details: "Details",
    dateOfBirth: "Date of birth",
    phone: "Phone",
    country: "Country",
    homeTimezone: "Home timezone",
    statusReason: "Status reason",
  },

  batchSetup: {
    timetable: "Timetable",
    noTimes: "No regular times yet. Add the first below.",
    starts: "Starts",
    minutes: "Minutes",
    type: "Type",
    teachers: "Teachers",
    teachersBlurb: "They see this class, take its registers and mark its work. The first one ticked leads.",
    from: "From",
    addTimetableFirst: "Add a timetable first.",
  },

  grades: {
    rubricHint: "Rubrics are scored per criterion, outside this grid.",
    pass: "Pass",
    fail: "Fail",
    notRecorded: "Not recorded",
    assessmentTitle: "Title",
    kind: "Kind",
    kindHelp: "Decides how it is weighted in the average.",
    markedAs: "Marked as",
    outOf: "Out of",
    whatAsked: "What the class is asked to do (optional)",
  },

  notes: {
    kindOfNote: "Kind of note",
    leaveEmpty: "Leave empty to skip",
    emptySkipped: "Empty boxes are skipped.",
    nobodyEnrolled: (noun: string) => `Nobody is enrolled in this ${noun} yet.`,
  },

  generate: {
    canLeave: "You can leave this page; generation carries on.",
    openReports: "Open these reports",
  },

  sessionActions: {
    whyCancelled: "Why it is cancelled",
    whyPlaceholder: "Why? (kept on the record)",
    newDate: "New date",
    newTime: "New time",
  },

  newBatch: {
    blurb: (sessions: string) => `Its timetable, teachers and ${sessions} come next, on its own page.`,
  },

  billingForms: {
    legalName: "Legal name on invoices",
    sendInvoicesTo: "Send invoices to",
    plan: "Plan",
    howYouPay: "How you will pay",
    trialStays: "Everything you set up during the trial stays exactly as it is.",
    whyLeaving: "Why are you leaving? (optional)",
    whyHelps: "It helps us, and you can leave it blank.",
    datePlaceholder: "YYYY-MM-DD",
  },

  enrol: {
    noOtherBatch: (noun: string) => `No other ${noun} is taking enrollments.`,
    from: "From",
    dateEmptyHint: "Leave the date empty for today, in the class\u2019s clock.",
    newStatus: "New status",
    moveTo: "Move to",
  },

  guardians: {
    none: (guardians: string) => `No ${guardians} yet.`,
    primary: "Primary",
    name: "Name",
    phone: "Phone",
  },

  newLearner: {
    blurb: "We check for someone already on file before adding.",
  },

  closures: {
    date: "Date",
    whatItIs: "What it is",
    examples: "Dashain, staff training, works",
  },

  newLocation: {
    title: "Add a location",
    blurb: "Somewhere you teach. Its timezone and week structure decide how classes there are scheduled.",
  },

  register: {
    download: "Download",
    rulesFor: (noun: string) => `Rules for this ${noun}:`,
    notCounted: (session: string) => `This type of ${session} is recorded but does not count toward attendance rates.`,
    cancelled: (session: string) => `This ${session} was cancelled.`,
    readOnly: "You can see this register but not change it.",
  },

  lists: {
    empty: "Nothing in this list yet.",
    name: "Name",
    colour: "Colour",
    colourPlaceholder: "#1B5FAA",
  },

  templateForm: {
    name: "Name",
    nameHelp: (guardians: string) => `For your own list; ${guardians} never see it.`,
    signOff: "Sign-off",
    signOffPlaceholder: "Warm regards,",
    signOffHelp: "The last line before your name.",
    sections: "Sections",
    forWhichBrand: "For which brand",
  },

  terminology: {
    whatItIs: "What it is",
    many: "Many",
    usedEverywhere: "Used everywhere: on screens, reports and emails.",
  },

  demo: {
    academies: "Demo academies",
    password: "Demo password",
    passwordHelp: "It is also the password of every demo account.",
  },

  invitation: {
    yourName: "Your name",
    choosePassword: "Choose a password",
  },

  portal: {
    noClasses: "No classes to show.",
    attendance: "Attendance",
    // Generic words, deliberately: a guardian's portal token cannot read the terminology API,
    // so there is no academy word to use here.
    noPeriod: "No period is running just now.",
    marks: "Marks",
    nothingMarked: "Nothing marked yet.",
    nextClasses: "Next classes",
    nothingScheduled: "Nothing scheduled.",
    nothingYet: "Nothing to show yet",
    noReports: "No reports yet",
    yourAcademy: "Your academy",
    emailAddress: "Email address",
  },

  signIn: {
    title: "Sign in",
    // Generic words, deliberately: nobody is signed in yet, so there is no academy whose
    // terminology could apply.
    blurb: "Staff accounts only. Guardians and learners do not have logins.",
    signupsPaused: "New accounts are paused for the moment. Please try again later.",
  },

  // Browser tab titles. A tab is read as often as a heading, so these are catalogue strings like
  // any other; a page whose title is the academy's own word for a thing takes it from terminology.
  titles: {
    createAccount: "Create an account",
    confirmAccount: "Confirm your account",
    signIn: "Sign in",
    team: "Team",
    yourAcademy: "Your academy",
    behaviour: "How the academy behaves",
    settings: "Settings",
    yourLists: "Your lists",
    reportTemplates: "What reports contain",
    cancel: "Cancel",
    billedFor: "What you are billed for",
    billing: "Billing",
    register: "Register",
    reports: "Reports",
    notes: "Notes",
    gradeBook: "Grade book",
    demoData: "Demo data",
    acceptInvitation: "Accept invitation",
    addLocation: "Add a location",
    location: "Location",
  },

  home: {
    greeting: (firstName: string) => `Hello, ${firstName}`,
    trialTitle: (daysLeft: number, endsOn: string | null) =>
      `Trial: ${daysLeft} ${daysLeft === 1 ? "day" : "days"} left` + (endsOn ? `, ending ${endsOn}` : ""),
    choosePlan: "Choose a plan",
    settingUp: "Getting set up",
    progress: (done: number, total: number) => `${done} of ${total} done`,
    // Appended to the progress line. It is the one piece of reassurance on this screen: an
    // academy that can already take a register is usable, whatever else is still blank.
    registersWork: " · Teachers can take registers now; the rest can wait.",
    stepDone: "Done",
    stepNotDone: "Not done yet",
    removeSampleConfirm: "Remove the sample class and everything recorded in it?",
    removingSample: "Removing…",
    removeSample: "Remove sample data",
    loadingSample: "Loading…",
    trySample: "Try it with a sample class",
    hideGuide: "Hide this guide",
    open: "Open",
    importSpreadsheet: "Import a spreadsheet",
    // %s is the academy's own word for its learners, from the terminology API.
    learnersBlurb: "Everyone you teach, and who receives their reports.",
    batchesBlurb: (sessions: string) => `Classes, their clocks and their ${sessions}.`,
  },
} as const;

/** The shape every other language has to fill. */
export type Dictionary = typeof en;
