# API Endpoints

Generated from CodeIgniter 3 controllers under `application/controllers/api` (static scan).

Base pattern (default CI routing):
- `/api/{subdir}/{Controller}` maps to `index()`
- `/api/{subdir}/{Controller}/{method}` maps to `method()`

Auth:
- Most endpoints require `Authorization: Bearer <token>` (JWT) header.

Accounts Reports (new):
- `GET /api/accounts/AccountsReport/trialBalance?from_date=YYYY-mm-dd&to_date=YYYY-mm-dd`
- `GET /api/accounts/AccountsReport/ledgerStatement?ledger_id={id}&from_date=YYYY-mm-dd&to_date=YYYY-mm-dd`
- `GET /api/accounts/AccountsReport/profitLoss?from_date=YYYY-mm-dd&to_date=YYYY-mm-dd`
- `GET /api/accounts/AccountsReport/balanceSheet?as_on_date=YYYY-mm-dd`

## /api/accounts/AccountGroup

- File: `application/controllers/api/accounts/AccountGroup.php`
- Class: `AccountGroup`

- GET /api/accounts/AccountGroup (index)
- GET /api/accounts/AccountGroup/view
- POST /api/accounts/AccountGroup/save
- POST /api/accounts/AccountGroup/update
- DELETE /api/accounts/AccountGroup/delete

## /api/accounts/AccountsReport

- File: `application/controllers/api/accounts/AccountsReport.php`
- Class: `AccountsReport`

- GET /api/accounts/AccountsReport/trialBalance
- GET /api/accounts/AccountsReport/ledgerStatement
- GET /api/accounts/AccountsReport/profitLoss
- GET /api/accounts/AccountsReport/balanceSheet

## /api/accounts/Category

- File: `application/controllers/api/accounts/Category.php`
- Class: `Category`

- ANY /api/accounts/Category/addcategory
- ANY /api/accounts/Category/editcategory
- ANY /api/accounts/Category/removecategory
- ANY /api/accounts/Category/categoryDropdown
- ANY /api/accounts/Category/subcategoryDropdown
- ANY /api/accounts/Category/fetchcategorybyid
- ANY /api/accounts/Category/fetchcategorytable
- ANY /api/accounts/Category/addsubcategory
- ANY /api/accounts/Category/editsubcategory
- ANY /api/accounts/Category/removesubcategory
- ANY /api/accounts/Category/fetchallsubcategory
- ANY /api/accounts/Category/fetchsubcategorybyid
- ANY /api/accounts/Category/fetchsubcategorytable
- ANY /api/accounts/Category/addunit
- ANY /api/accounts/Category/editunit
- ANY /api/accounts/Category/removeunit
- ANY /api/accounts/Category/unitDropdown
- ANY /api/accounts/Category/fetchunitbyid
- ANY /api/accounts/Category/fetchunit

## /api/accounts/Expense

- File: `application/controllers/api/accounts/Expense.php`
- Class: `Expense`

- GET /api/accounts/Expense (index)
- GET /api/accounts/Expense/ledgers
- POST /api/accounts/Expense/save
- GET /api/accounts/Expense/view
- DELETE /api/accounts/Expense/delete

## /api/accounts/Leadger

- File: `application/controllers/api/accounts/Leadger.php`
- Class: `Ledger`

- GET /api/accounts/Leadger (index)

## /api/accounts/Ledger

- File: `application/controllers/api/accounts/Ledger.php`
- Class: `Ledger`

- GET /api/accounts/Ledger (index)
- GET /api/accounts/Ledger/view
- POST /api/accounts/Ledger/save
- POST /api/accounts/Ledger/update
- DELETE /api/accounts/Ledger/delete
- GET /api/accounts/Ledger/dropdown

## /api/accounts/PaymentMode

- File: `application/controllers/api/accounts/PaymentMode.php`
- Class: `PaymentMode`

- GET /api/accounts/PaymentMode (index)
- GET /api/accounts/PaymentMode/view
- POST /api/accounts/PaymentMode/save
- POST /api/accounts/PaymentMode/update
- DELETE /api/accounts/PaymentMode/delete

## /api/accounts/Product

- File: `application/controllers/api/accounts/Product.php`
- Class: `Product`

- ANY /api/accounts/Product/addproduct
- ANY /api/accounts/Product/editproduct
- ANY /api/accounts/Product/removeproduct
- ANY /api/accounts/Product/productdropdown
- ANY /api/accounts/Product/productdropdownAccounts
- ANY /api/accounts/Product/getproductbyid
- ANY /api/accounts/Product/fetchproducttable
- ANY /api/accounts/Product/searchproductbyNameandBarcode
- ANY /api/accounts/Product/sellproduct
- ANY /api/accounts/Product/purchaseProduct
- ANY /api/accounts/Product/searchVendorbyName
- ANY /api/accounts/Product/getstoreSellReports
- ANY /api/accounts/Product/addStock

## /api/accounts/StockIssue

- File: `application/controllers/api/accounts/StockIssue.php`
- Class: `StockIssue`
- Schema: `database/store_stock_issue_module.sql`
- Docs: `docs/api/store-stock-issue.md`

- POST /api/accounts/StockIssue/create
- GET /api/accounts/StockIssue/products
- GET /api/accounts/StockIssue/recipients
- GET /api/accounts/StockIssue/issueTypes
- GET /api/accounts/StockIssue/ledgers
- GET /api/accounts/StockIssue/list
- GET /api/accounts/StockIssue/view
- GET /api/accounts/StockIssue/report
- GET /api/accounts/StockIssue/staffHistory
- GET /api/accounts/StockIssue/departmentConsumption
- GET /api/accounts/StockIssue/expenseReport
- GET /api/accounts/StockIssue/stockMovement

## /api/accounts/Vendor

- File: `application/controllers/api/accounts/Vendor.php`
- Class: `Vendor`

- ANY /api/accounts/Vendor/addvendor
- ANY /api/accounts/Vendor/editVendor
- ANY /api/accounts/Vendor/removecategory
- ANY /api/accounts/Vendor/vendorlist
- ANY /api/accounts/Vendor/vendordetailsbyid
- ANY /api/accounts/Vendor/vendorTable

## /api/accounts/Warehouse

- File: `application/controllers/api/accounts/Warehouse.php`
- Class: `Warehouse`

- ANY /api/accounts/Warehouse/add
- ANY /api/accounts/Warehouse/list
- ANY /api/accounts/Warehouse/edit
- ANY /api/accounts/Warehouse/fetchbyid
- ANY /api/accounts/Warehouse/remove

## /api/admin/Admin

- File: `application/controllers/api/admin/Admin.php`
- Class: `Admin`

- ANY /api/admin/Admin/add_branch
- ANY /api/admin/Admin/editbranch
- ANY /api/admin/Admin/removebranch
- ANY /api/admin/Admin/getbranchdata
- ANY /api/admin/Admin/branchstatusUpdate
- ANY /api/admin/Admin/servicelist
- ANY /api/admin/Admin/branchDropdown
- ANY /api/admin/Admin/addpermissionofRole
- ANY /api/admin/Admin/getadminMenu
- ANY /api/admin/Admin/getMenuandSubmenu
- ANY /api/admin/Admin/branchTable
- ANY /api/admin/Admin/AdminDashboard
- ANY /api/admin/Admin/payonline
- ANY /api/admin/Admin/paymentLink
- ANY /api/admin/Admin/paymentVerify
- ANY /api/admin/Admin/webhookforpayementErphdfc
- ANY /api/admin/Admin/webhookforpayementErp
- ANY /api/admin/Admin/fetchPaymentLinkData

## /api/admin/AdminDashboard

- File: `application/controllers/api/admin/AdminDashboard.php`
- Class: `AdminDashboard`

- ANY /api/admin/AdminDashboard/incomeExpenseDonutchartforAdmin
- ANY /api/admin/AdminDashboard/attendenceDountChartforAdmin
- ANY /api/admin/AdminDashboard/incomePiechartforAdmin
- ANY /api/admin/AdminDashboard/expensePiechartforAdmin
- ANY /api/admin/AdminDashboard/getSalarybarchartforAdmin

## /api/admin/AdminInvoice

- File: `application/controllers/api/admin/AdminInvoice.php`
- Class: `AdminInvoice`

- ANY /api/admin/AdminInvoice/invoice

## /api/admin/AdminLogin

- File: `application/controllers/api/admin/AdminLogin.php`
- Class: `AdminLogin`

- ANY /api/admin/AdminLogin (index)
- ANY /api/admin/AdminLogin/adminpasslogin
- ANY /api/admin/AdminLogin/BranchPassLogin

## /api/admin/IncomeExpenseReport

- File: `application/controllers/api/admin/IncomeExpenseReport.php`
- Class: `IncomeExpenseReport`

- ANY /api/admin/IncomeExpenseReport (index)
- ANY /api/admin/IncomeExpenseReport/incomeexpensebybranchID

## /api/asset/Asset

- File: `application/controllers/api/asset/Asset.php`
- Class: `Asset`

- POST /api/asset/Asset/add
- POST /api/asset/Asset/edit
- GET /api/asset/Asset/detail
- GET /api/asset/Asset/list
- GET /api/asset/Asset/history
- POST /api/asset/Asset/uploadDocument
- GET /api/asset/Asset/documents

## /api/asset/AssetAllocation

- File: `application/controllers/api/asset/AssetAllocation.php`
- Class: `AssetAllocation`

- POST /api/asset/AssetAllocation/allocate
- POST /api/asset/AssetAllocation/reallocate
- POST /api/asset/AssetAllocation/returnAsset
- POST /api/asset/AssetAllocation/transfer
- GET /api/asset/AssetAllocation/history
- GET /api/asset/AssetAllocation/transferHistory

## /api/asset/AssetAudit

- File: `application/controllers/api/asset/AssetAudit.php`
- Class: `AssetAudit`

- POST /api/asset/AssetAudit/start
- POST /api/asset/AssetAudit/recordItem
- POST /api/asset/AssetAudit/complete
- GET /api/asset/AssetAudit/items
- GET /api/asset/AssetAudit/list

## /api/asset/AssetCategory

- File: `application/controllers/api/asset/AssetCategory.php`
- Class: `AssetCategory`

- POST /api/asset/AssetCategory/add
- POST /api/asset/AssetCategory/edit
- POST /api/asset/AssetCategory/status
- DELETE /api/asset/AssetCategory/delete/{id}
- GET /api/asset/AssetCategory/list
- GET /api/asset/AssetCategory/dropdown

## /api/asset/AssetDepreciation

- File: `application/controllers/api/asset/AssetDepreciation.php`
- Class: `AssetDepreciation`

- POST /api/asset/AssetDepreciation/run
- GET /api/asset/AssetDepreciation/list

## /api/asset/AssetDisposal

- File: `application/controllers/api/asset/AssetDisposal.php`
- Class: `AssetDisposal`

- POST /api/asset/AssetDisposal/dispose
- GET /api/asset/AssetDisposal/list

## /api/asset/AssetLocation

- File: `application/controllers/api/asset/AssetLocation.php`
- Class: `AssetLocation`

- POST /api/asset/AssetLocation/add
- POST /api/asset/AssetLocation/edit
- POST /api/asset/AssetLocation/status
- DELETE /api/asset/AssetLocation/delete/{id}
- GET /api/asset/AssetLocation/list
- GET /api/asset/AssetLocation/dropdown

## /api/asset/AssetMaintenance

- File: `application/controllers/api/asset/AssetMaintenance.php`
- Class: `AssetMaintenance`

- POST /api/asset/AssetMaintenance/add
- POST /api/asset/AssetMaintenance/complete
- GET /api/asset/AssetMaintenance/list

## /api/asset/AssetPurchase

- File: `application/controllers/api/asset/AssetPurchase.php`
- Class: `AssetPurchase`

- POST /api/asset/AssetPurchase/add
- POST /api/asset/AssetPurchase/registerAssets
- GET /api/asset/AssetPurchase/items
- GET /api/asset/AssetPurchase/list

## /api/asset/AssetReport

- File: `application/controllers/api/asset/AssetReport.php`
- Class: `AssetReport`

- GET /api/asset/AssetReport/dashboard
- GET /api/asset/AssetReport/register
- GET /api/asset/AssetReport/allocation
- GET /api/asset/AssetReport/maintenance
- GET /api/asset/AssetReport/depreciation
- GET /api/asset/AssetReport/audit
- GET /api/asset/AssetReport/disposal

## /api/asset/AssetType

- File: `application/controllers/api/asset/AssetType.php`
- Class: `AssetType`

- POST /api/asset/AssetType/add
- POST /api/asset/AssetType/edit
- POST /api/asset/AssetType/status
- DELETE /api/asset/AssetType/delete/{id}
- GET /api/asset/AssetType/list
- GET /api/asset/AssetType/dropdown

Full request/response documentation: `docs/api/asset-management.md`.

## /api/AttendenceReport

- File: `application/controllers/api/AttendenceReport.php`
- Class: `AttendenceReport`

- ANY /api/AttendenceReport/studentmonthlyAttendencebyclass
- ANY /api/AttendenceReport/getStududentMonthlyById
- ANY /api/AttendenceReport/studentyearlyAttendenceReport
- ANY /api/AttendenceReport/yearlyAttendenceReportbyStuID
- ANY /api/AttendenceReport/getStaffMonthlyById
- ANY /api/AttendenceReport/getStudentfullmonthReport
- ANY /api/AttendenceReport/staffAttendanceList
- ANY /api/AttendenceReport/staffmonthlyAttendenceReport_new

## /api/Batch

- File: `application/controllers/api/Batch.php`
- Class: `Batch`

- ANY /api/Batch/assignBatchTime
- ANY /api/Batch/findbatchByClass

## /api/Branch

- File: `application/controllers/api/Branch.php`
- Class: `Branch`

- POST /api/Branch/BranchLogin
- ANY /api/Branch/staffLogin
- ANY /api/Branch/add_branch
- ANY /api/Branch/branchdetailsForstudent
- ANY /api/Branch/brachdetailsForstaff
- ANY /api/Branch/getRoledropdownforBranch
- ANY /api/Branch/getbranchProfile
- ANY /api/Branch/resetPassword

## /api/branchapi/Academy

- File: `application/controllers/api/branchapi/Academy.php`
- Class: `Academy`

- ANY /api/branchapi/Academy/addsubjects
- ANY /api/branchapi/Academy/subjectShowdata
- ANY /api/branchapi/Academy/subjectdropdown
- ANY /api/branchapi/Academy/subjecttableList
- POST /api/branchapi/Academy/editsubject
- DELETE /api/branchapi/Academy/deletesubject
- POST /api/branchapi/Academy/addsections
- POST /api/branchapi/Academy/editsection
- ANY /api/branchapi/Academy/deletesection
- ANY /api/branchapi/Academy/classdropdownlist
- ANY /api/branchapi/Academy/sectionlist
- ANY /api/branchapi/Academy/sectionoftheClass
- ANY /api/branchapi/Academy/sectiontableList
- ANY /api/branchapi/Academy/sectionShowdata
- ANY /api/branchapi/Academy/addclasses
- POST /api/branchapi/Academy/classShowdata
- POST /api/branchapi/Academy/editclass
- ANY /api/branchapi/Academy/classestableList
- ANY /api/branchapi/Academy/deleteclass
- ANY /api/branchapi/Academy/addcategory
- ANY /api/branchapi/Academy/editcategory
- ANY /api/branchapi/Academy/getcategoryData
- ANY /api/branchapi/Academy/deletecategory
- ANY /api/branchapi/Academy/getcategoryTable
- ANY /api/branchapi/Academy/categoryDropdown
- ANY /api/branchapi/Academy/categoryDropdownNew
- ANY /api/branchapi/Academy/addholidays
- ANY /api/branchapi/Academy/markasHoliday
- ANY /api/branchapi/Academy/editholidays
- ANY /api/branchapi/Academy/getByIdholidays
- ANY /api/branchapi/Academy/deleteholiday
- ANY /api/branchapi/Academy/holidaytablelist
- ANY /api/branchapi/Academy/getClassSubject
- ANY /api/branchapi/Academy/classSubjectdropdown
- ANY /api/branchapi/Academy/getClassSubjectdropdown
- ANY /api/branchapi/Academy/SubjectExtracurricular
- ANY /api/branchapi/Academy/holidayList
- ANY /api/branchapi/Academy/assign_class_subjects
- ANY /api/branchapi/Academy/getSubjectsbyClass
- ANY /api/branchapi/Academy/editSubjectsbyClass
- ANY /api/branchapi/Academy/getstudentClasssubjectByStudentId
- ANY /api/branchapi/Academy/removeAssignStudentSubject
- ANY /api/branchapi/Academy/updateAssignSubject
- ANY /api/branchapi/Academy/unAssigneStudentSubject
- ANY /api/branchapi/Academy/getSubjectsbyClassaslablevalue
- ANY /api/branchapi/Academy/getweekdayslist
- ANY /api/branchapi/Academy/assignClasstoTeacher
- ANY /api/branchapi/Academy/getSubjectsofTeacherbyTeacherID
- ANY /api/branchapi/Academy/getassignedSubjectsofTeacher
- ANY /api/branchapi/Academy/deleteTeacherSub
- ANY /api/branchapi/Academy/addtransferCertificatedata
- ANY /api/branchapi/Academy/gettransferCertificate
- ANY /api/branchapi/Academy/getClasswithSection
- ANY /api/branchapi/Academy/addTimeGroup
- ANY /api/branchapi/Academy/getTimeGroupDropDown
- ANY /api/branchapi/Academy/getTimeGroupTable
- ANY /api/branchapi/Academy/getTimeGroupDataById
- ANY /api/branchapi/Academy/editTimeGroup
- ANY /api/branchapi/Academy/deleteTimeGroup
- ANY /api/branchapi/Academy/assignTimeGroup
- ANY /api/branchapi/Academy/getAssignedTimeGroupTable
- ANY /api/branchapi/Academy/getClassIdByTimeGroup
- ANY /api/branchapi/Academy/getAssignedTimeGroupDataById
- ANY /api/branchapi/Academy/checkTeacherTimeTableOverlap
- ANY /api/branchapi/Academy/addWeeklyTimeTable
- ANY /api/branchapi/Academy/getWeeklyTimeTable
- ANY /api/branchapi/Academy/gettechersSubject
- ANY /api/branchapi/Academy/gettimetablebyteacherid
- ANY /api/branchapi/Academy/getNotesTable
- ANY /api/branchapi/Academy/uploadNotes
- ANY /api/branchapi/Academy/addNotes
- ANY /api/branchapi/Academy/addcoscholastic_category
- ANY /api/branchapi/Academy/getcoscholastic_category
- ANY /api/branchapi/Academy/coscholastic_categorydropdown
- ANY /api/branchapi/Academy/coscholasticCategoryDelete
- ANY /api/branchapi/Academy/add_coscholastic_skill
- ANY /api/branchapi/Academy/getcoscholastic
- ANY /api/branchapi/Academy/deleteCoscholastic
- ANY /api/branchapi/Academy/getscholasticCategoryByClassId
- ANY /api/branchapi/Academy/addsyllabus
- ANY /api/branchapi/Academy/editsyllabus
- ANY /api/branchapi/Academy/getsyllabusTable
- ANY /api/branchapi/Academy/deletesyllabus

## /api/branchapi/communication/Message

- File: `application/controllers/api/branchapi/communication/Message.php`
- Class: `Message`

- ANY /api/branchapi/communication/Message (index)
- ANY /api/branchapi/communication/Message/Whatsapp
- ANY /api/branchapi/communication/Message/studentsearchbyName
- ANY /api/branchapi/communication/Message/studentDropdownbyClass
- ANY /api/branchapi/communication/Message/staffsearchbyname
- ANY /api/branchapi/communication/Message/uploadFile
- ANY /api/branchapi/communication/Message/createWhatsappGroup
- ANY /api/branchapi/communication/Message/whatappgroupList

## /api/branchapi/communication/Notification

- File: `application/controllers/api/branchapi/communication/Notification.php`
- Class: `Notification`

- ANY /api/branchapi/communication/Notification (index)
- ANY /api/branchapi/communication/Notification/noticeTable
- ANY /api/branchapi/communication/Notification/addMeeting
- ANY /api/branchapi/communication/Notification/editMeeting
- ANY /api/branchapi/communication/Notification/getMeetingDataById
- ANY /api/branchapi/communication/Notification/meetingTable
- ANY /api/branchapi/communication/Notification/deleteMeeting
- ANY /api/branchapi/communication/Notification/addMeetingAttendanceView

## /api/branchapi/Dashboard

- File: `application/controllers/api/branchapi/Dashboard.php`
- Class: `Dashboard`

- ANY /api/branchapi/Dashboard (index)
- ANY /api/branchapi/Dashboard/branchStatus
- ANY /api/branchapi/Dashboard/incomeVSexpenseBarChartforBranch
- ANY /api/branchapi/Dashboard/paymentreceivePiechart
- GET /api/branchapi/Dashboard/getBranchNotifications
- GET /api/branchapi/Dashboard/getStudentBirthday

## /api/branchapi/Expense

- File: `application/controllers/api/branchapi/Expense.php`
- Class: `Expense`

- ANY /api/branchapi/Expense/addexpensehead
- ANY /api/branchapi/Expense/editexpensehead
- ANY /api/branchapi/Expense/expenseheadDropdown
- ANY /api/branchapi/Expense/expenseheadTableList
- ANY /api/branchapi/Expense/expenseheadShowdata
- ANY /api/branchapi/Expense/deleteexpensehead
- ANY /api/branchapi/Expense/addexpense
- ANY /api/branchapi/Expense/editexpense
- ANY /api/branchapi/Expense/expenseTableList
- ANY /api/branchapi/Expense/expenseShowdata
- ANY /api/branchapi/Expense/deleteExpense
- ANY /api/branchapi/Expense/searchexpensebydates
- ANY /api/branchapi/Expense/expenseVoucherbyID

## /api/branchapi/FeesCollection

- File: `application/controllers/api/branchapi/FeesCollection.php`
- Class: `FeesCollection`

- ANY /api/branchapi/FeesCollection/addfeestype
- ANY /api/branchapi/FeesCollection/editfeesType
- ANY /api/branchapi/FeesCollection/feesTypeShowdata
- ANY /api/branchapi/FeesCollection/deletefeesType
- ANY /api/branchapi/FeesCollection/feesTypeDropdown
- ANY /api/branchapi/FeesCollection/feesTypeTable
- ANY /api/branchapi/FeesCollection/feestypeDuration
- ANY /api/branchapi/FeesCollection/addfeesMaster
- ANY /api/branchapi/FeesCollection/editfeesMaster
- ANY /api/branchapi/FeesCollection/feesMasterShowdata
- ANY /api/branchapi/FeesCollection/deletefeesMaster
- ANY /api/branchapi/FeesCollection/feesmasterTable
- ANY /api/branchapi/FeesCollection/extraCurricularActivitiesFess
- ANY /api/branchapi/FeesCollection/extracurricularFees
- ANY /api/branchapi/FeesCollection/addfeesdiscount
- ANY /api/branchapi/FeesCollection/editfeesdiscount
- ANY /api/branchapi/FeesCollection/deletefeesdiscount
- ANY /api/branchapi/FeesCollection/fetchfeesdiscount
- ANY /api/branchapi/FeesCollection/fetchfeesdiscountbyid
- ANY /api/branchapi/FeesCollection/feesdiscountDropdown
- ANY /api/branchapi/FeesCollection/addfeesgroup
- ANY /api/branchapi/FeesCollection/editfeesgroup
- ANY /api/branchapi/FeesCollection/feesgroupShowdata
- ANY /api/branchapi/FeesCollection/deletefeesgroup
- ANY /api/branchapi/FeesCollection/feesgroupDropdown
- ANY /api/branchapi/FeesCollection/feesgroupTable

## /api/branchapi/Frontoffice

- File: `application/controllers/api/branchapi/Frontoffice.php`
- Class: `Frontoffice`

- ANY /api/branchapi/Frontoffice/addenquiry
- ANY /api/branchapi/Frontoffice/editenquiry
- ANY /api/branchapi/Frontoffice/enquirytablelist
- ANY /api/branchapi/Frontoffice/searchadmissionEnquiry
- ANY /api/branchapi/Frontoffice/admissionenqueryShowdata
- ANY /api/branchapi/Frontoffice/delete_enquiry
- ANY /api/branchapi/Frontoffice/frontofficegetSource
- ANY /api/branchapi/Frontoffice/addvisitors
- ANY /api/branchapi/Frontoffice/editvisitorsdata
- ANY /api/branchapi/Frontoffice/deletevisitors
- ANY /api/branchapi/Frontoffice/visitorbookShowdata
- ANY /api/branchapi/Frontoffice/visitortablelist
- ANY /api/branchapi/Frontoffice/addgenaralcalls
- ANY /api/branchapi/Frontoffice/editgenaralcall
- ANY /api/branchapi/Frontoffice/deletegeneralcalls
- ANY /api/branchapi/Frontoffice/generalcallsShowdata
- ANY /api/branchapi/Frontoffice/generalcalltablelist
- ANY /api/branchapi/Frontoffice/addpostaldispatch
- ANY /api/branchapi/Frontoffice/editpostaldispatch
- ANY /api/branchapi/Frontoffice/deletepostalreceivedispatch
- ANY /api/branchapi/Frontoffice/postaldispatchreceiveShowdata
- ANY /api/branchapi/Frontoffice/postaldispatchtablelist
- ANY /api/branchapi/Frontoffice/addpostalrecive
- ANY /api/branchapi/Frontoffice/editpostalrecive
- ANY /api/branchapi/Frontoffice/postalrecivetablelist
- ANY /api/branchapi/Frontoffice/addcomplaint
- ANY /api/branchapi/Frontoffice/editcomplaint
- ANY /api/branchapi/Frontoffice/complainttablelist
- ANY /api/branchapi/Frontoffice/complaintShowdata
- ANY /api/branchapi/Frontoffice/deletecomplaint
- ANY /api/branchapi/Frontoffice/addsource
- ANY /api/branchapi/Frontoffice/editsource
- ANY /api/branchapi/Frontoffice/deletesource
- ANY /api/branchapi/Frontoffice/sourceShowdata
- ANY /api/branchapi/Frontoffice/sourcetablelist
- ANY /api/branchapi/Frontoffice/addcomplaint_type
- ANY /api/branchapi/Frontoffice/editcomplaint_type
- ANY /api/branchapi/Frontoffice/deletecomplaint_type
- ANY /api/branchapi/Frontoffice/complaint_typetablelist
- ANY /api/branchapi/Frontoffice/complaintTypeShowdata
- ANY /api/branchapi/Frontoffice/complainttypedropdown
- ANY /api/branchapi/Frontoffice/addreference
- ANY /api/branchapi/Frontoffice/editreference
- ANY /api/branchapi/Frontoffice/deletereference
- ANY /api/branchapi/Frontoffice/referencetablelist
- ANY /api/branchapi/Frontoffice/referenceShowdata
- ANY /api/branchapi/Frontoffice/referencedropdown
- ANY /api/branchapi/Frontoffice/addvisitors_purpose
- ANY /api/branchapi/Frontoffice/editvisitors_purpose
- ANY /api/branchapi/Frontoffice/deletevisitors_purpose
- ANY /api/branchapi/Frontoffice/purposetablelist
- ANY /api/branchapi/Frontoffice/visitorpurposeShowdata
- ANY /api/branchapi/Frontoffice/purposedropdown
- ANY /api/branchapi/Frontoffice/addid_card
- ANY /api/branchapi/Frontoffice/editid_card
- ANY /api/branchapi/Frontoffice/deleteid_card
- ANY /api/branchapi/Frontoffice/IDcarddropdown
- ANY /api/branchapi/Frontoffice/uploadfrontofficeDocument
- ANY /api/branchapi/Frontoffice/getfrontpagedata
- ANY /api/branchapi/Frontoffice/getfrontpagecallsdata

## /api/branchapi/Gallery

- File: `application/controllers/api/branchapi/Gallery.php`
- Class: `Gallery`

- ANY /api/branchapi/Gallery/addgallery
- ANY /api/branchapi/Gallery/editgallery
- ANY /api/branchapi/Gallery/galleryTableList
- ANY /api/branchapi/Gallery/getgallerycategoryList
- ANY /api/branchapi/Gallery/getgalleryDatabyID
- ANY /api/branchapi/Gallery/deletegallery
- ANY /api/branchapi/Gallery/addgalleryCategory
- ANY /api/branchapi/Gallery/editgallerycategory
- ANY /api/branchapi/Gallery/getGalleryCatDropdown
- ANY /api/branchapi/Gallery/gallerycategoryTableList
- ANY /api/branchapi/Gallery/getGallerycatDatabyID
- ANY /api/branchapi/Gallery/deletegalleryCategory
- ANY /api/branchapi/Gallery/upload_galleryimage

## /api/branchapi/GeneralSettings

- File: `application/controllers/api/branchapi/GeneralSettings.php`
- Class: `GeneralSettings`

- ANY /api/branchapi/GeneralSettings/addfeesreceipt
- ANY /api/branchapi/GeneralSettings/feereceiptdata
- ANY /api/branchapi/GeneralSettings/addorganizationSetting
- ANY /api/branchapi/GeneralSettings/firebaseJsonUpload
- ANY /api/branchapi/GeneralSettings/addFeesInfo
- ANY /api/branchapi/GeneralSettings/getFeesInfo
- ANY /api/branchapi/GeneralSettings/organizationsettingsData
- ANY /api/branchapi/GeneralSettings/getorganizationsettingsData
- ANY /api/branchapi/GeneralSettings/currencyDropdown
- ANY /api/branchapi/GeneralSettings/contrycodeDropdown
- ANY /api/branchapi/GeneralSettings/timezoneDropdown
- ANY /api/branchapi/GeneralSettings/getAffliatedBoardsDropDown
- ANY /api/branchapi/GeneralSettings/addsession
- ANY /api/branchapi/GeneralSettings/firsttime_settings_addsession
- ANY /api/branchapi/GeneralSettings/editsession
- ANY /api/branchapi/GeneralSettings/deletesession
- ANY /api/branchapi/GeneralSettings/sessiondropdown
- ANY /api/branchapi/GeneralSettings/setsession
- ANY /api/branchapi/GeneralSettings/sessiontable
- ANY /api/branchapi/GeneralSettings/currentsession
- ANY /api/branchapi/GeneralSettings/addWhatsappAlertSetting
- ANY /api/branchapi/GeneralSettings/addsmsdetails
- ANY /api/branchapi/GeneralSettings/alertdropdown
- ANY /api/branchapi/GeneralSettings/addsmsalertsetting
- ANY /api/branchapi/GeneralSettings/smsalertsettingData
- ANY /api/branchapi/GeneralSettings/smsdetailsData
- ANY /api/branchapi/GeneralSettings/feesReceiptSetting
- ANY /api/branchapi/GeneralSettings/feesReceiptSettingData
- ANY /api/branchapi/GeneralSettings/addshift
- ANY /api/branchapi/GeneralSettings/editshift
- ANY /api/branchapi/GeneralSettings/shiftShowdata
- ANY /api/branchapi/GeneralSettings/deleteshift
- ANY /api/branchapi/GeneralSettings/shiftDropdown
- ANY /api/branchapi/GeneralSettings/shiftTable
- ANY /api/branchapi/GeneralSettings/getlatefine
- ANY /api/branchapi/GeneralSettings/updatelatefine
- ANY /api/branchapi/GeneralSettings/updateinoutsettings
- ANY /api/branchapi/GeneralSettings/about_us
- ANY /api/branchapi/GeneralSettings/terms
- ANY /api/branchapi/GeneralSettings/privacy
- ANY /api/branchapi/GeneralSettings/getlegalpage
- ANY /api/branchapi/GeneralSettings/addsetting_allowances_dedection
- ANY /api/branchapi/GeneralSettings/updatesetting_allowances_dedection
- ANY /api/branchapi/GeneralSettings/getsetting_allowances_dedection
- ANY /api/branchapi/GeneralSettings/getsetting_allowances_dedectionById
- ANY /api/branchapi/GeneralSettings/getsetting_allowances_dedectionBranch
- ANY /api/branchapi/GeneralSettings/upload_signature
- ANY /api/branchapi/GeneralSettings/getIDcardHeaderFooter
- ANY /api/branchapi/GeneralSettings/getmarkssheetTemplate
- ANY /api/branchapi/GeneralSettings/assign_templete
- ANY /api/branchapi/GeneralSettings/getassign_templete
- ANY /api/branchapi/GeneralSettings/gettemplateDetailsByClassId
- ANY /api/branchapi/GeneralSettings/deleteTemplate
- ANY /api/branchapi/GeneralSettings/deletePayrollAllowncesDedection

## /api/branchapi/Homeworks

- File: `application/controllers/api/branchapi/Homeworks.php`
- Class: `Homeworks`

- ANY /api/branchapi/Homeworks/addHomework
- ANY /api/branchapi/Homeworks/updateHomework
- ANY /api/branchapi/Homeworks/showHomeWork
- ANY /api/branchapi/Homeworks/deleteHomework
- ANY /api/branchapi/Homeworks/gethomeworklistByClassSection
- ANY /api/branchapi/Homeworks/gethomeworklistByClassSectionBranch
- ANY /api/branchapi/Homeworks/studentsubmissionList
- ANY /api/branchapi/Homeworks/uploadhomework
- ANY /api/branchapi/Homeworks/givemarkstoHomework

## /api/branchapi/HumanResource

- File: `application/controllers/api/branchapi/HumanResource.php`
- Class: `HumanResource`

- ANY /api/branchapi/HumanResource/adddesignation
- ANY /api/branchapi/HumanResource/editdesignation
- ANY /api/branchapi/HumanResource/designationShowdata
- ANY /api/branchapi/HumanResource/deletedesignation
- ANY /api/branchapi/HumanResource/designationDropdown
- ANY /api/branchapi/HumanResource/designationTable
- ANY /api/branchapi/HumanResource/adddepartment
- ANY /api/branchapi/HumanResource/departmenttypeTable
- ANY /api/branchapi/HumanResource/editdepartment
- ANY /api/branchapi/HumanResource/deletedepartment
- ANY /api/branchapi/HumanResource/departmentDropdown
- ANY /api/branchapi/HumanResource/departmentShowdata
- ANY /api/branchapi/HumanResource/addleavetype
- ANY /api/branchapi/HumanResource/editleavetype
- ANY /api/branchapi/HumanResource/LeavetypeTable
- ANY /api/branchapi/HumanResource/deleteleavetype
- ANY /api/branchapi/HumanResource/leavetypeShowdata
- ANY /api/branchapi/HumanResource/leavetypeDropdown
- ANY /api/branchapi/HumanResource/applyLeave
- ANY /api/branchapi/HumanResource/LeaveTable
- ANY /api/branchapi/HumanResource/leaverequestTable
- ANY /api/branchapi/HumanResource/approveleaveRequest
- ANY /api/branchapi/HumanResource/getpayrolebyRole
- ANY /api/branchapi/HumanResource/getpayrollbyID
- ANY /api/branchapi/HumanResource/generatePayslip
- ANY /api/branchapi/HumanResource/monthlyPayRolereport
- ANY /api/branchapi/HumanResource/getStaffPayroleByStaffID
- ANY /api/branchapi/HumanResource/payslip

## /api/branchapi/Income

- File: `application/controllers/api/branchapi/Income.php`
- Class: `Income`

- ANY /api/branchapi/Income/addincome
- ANY /api/branchapi/Income/editincome
- ANY /api/branchapi/Income/incomeTableList
- ANY /api/branchapi/Income/incomeShowdata
- ANY /api/branchapi/Income/deleteincome
- ANY /api/branchapi/Income/addincomehead
- ANY /api/branchapi/Income/editincomehead
- ANY /api/branchapi/Income/incomeheadDropdown
- ANY /api/branchapi/Income/incomeheadTableList
- ANY /api/branchapi/Income/incomeheadShowdata
- ANY /api/branchapi/Income/deleteincomehead
- ANY /api/branchapi/Income/searchincomebydates

## /api/branchapi/Library

- File: `application/controllers/api/branchapi/Library.php`
- Class: `Library`

- ANY /api/branchapi/Library/addBook
- ANY /api/branchapi/Library/uploadcsv
- ANY /api/branchapi/Library/editbook
- ANY /api/branchapi/Library/booksShowdata
- ANY /api/branchapi/Library/booktable
- ANY /api/branchapi/Library/deletebooks
- ANY /api/branchapi/Library/addBookCategory
- ANY /api/branchapi/Library/editBookCategory
- ANY /api/branchapi/Library/bookCategoryShowdata
- ANY /api/branchapi/Library/BookCategorytable
- ANY /api/branchapi/Library/deleteBookCategory
- ANY /api/branchapi/Library/bookCategorydropdown
- ANY /api/branchapi/Library/studenttableForLibrary
- ANY /api/branchapi/Library/studentsearchByNameID
- ANY /api/branchapi/Library/addmembershipforStudent
- ANY /api/branchapi/Library/removemembershipforStudent
- ANY /api/branchapi/Library/booksearchBybookname
- ANY /api/branchapi/Library/issueLibrarybook
- ANY /api/branchapi/Library/returnedLibrarybook
- ANY /api/branchapi/Library/searchStudentandBook
- ANY /api/branchapi/Library/notissuedBooklistbyID
- ANY /api/branchapi/Library/issuedBookList
- ANY /api/branchapi/Library/yeardropdownforLibrary
- ANY /api/branchapi/Library/monthdropdownforLibrary
- ANY /api/branchapi/Library/studentMemberId
- ANY /api/branchapi/Library/bookSearchByBarCode
- ANY /api/branchapi/Library/memberDropdown

## /api/branchapi/ReportGraph

- File: `application/controllers/api/branchapi/ReportGraph.php`
- Class: `ReportGraph`

- ANY /api/branchapi/ReportGraph/frontOfficeEnquiryReport
- ANY /api/branchapi/ReportGraph/frontOfficeVisitorReport
- ANY /api/branchapi/ReportGraph/feesCollectionReport
- ANY /api/branchapi/ReportGraph/feesCollectionReportWeeklyReport
- ANY /api/branchapi/ReportGraph/IncomeReportgraph
- ANY /api/branchapi/ReportGraph/IncomeweeklyReportgraph
- ANY /api/branchapi/ReportGraph/ExpenseReportgraph
- ANY /api/branchapi/ReportGraph/expenseweeklyReportgraph
- ANY /api/branchapi/ReportGraph/studentcompletedReportgraph
- ANY /api/branchapi/ReportGraph/studentpendingReportgraph
- ANY /api/branchapi/ReportGraph/monthlyPayroleReportgraph
- ANY /api/branchapi/ReportGraph/staffPresentvsAbsentmonthlyReportgraph
- ANY /api/branchapi/ReportGraph/libraryIssuevsReturnmonthlyReportgraph
- ANY /api/branchapi/ReportGraph/libraryIssuevsReturnWeeklyReportgraph
- ANY /api/branchapi/ReportGraph/homeworkGivenvsSubmittedmonthlyReportgraph
- ANY /api/branchapi/ReportGraph/homeworkGivenvsSubmittedWeeklyReportgraph
- ANY /api/branchapi/ReportGraph/studentPresentvsAbsentmonthlyReportgraph
- ANY /api/branchapi/ReportGraph/studentPresentvsAbsentweeklyReportgraph
- ANY /api/branchapi/ReportGraph/noticeStaffvsStudentmonthlyReportgraph
- ANY /api/branchapi/ReportGraph/noticeStaffvsStudentweeklyReportgraph
- ANY /api/branchapi/ReportGraph/transportMonthlyReportgraph
- ANY /api/branchapi/ReportGraph/transportweeklyReportgraph
- ANY /api/branchapi/ReportGraph/storesellvsbuymonthlyReportgraph
- ANY /api/branchapi/ReportGraph/examMonthlyReportgraph
- ANY /api/branchapi/ReportGraph/examweeklyReportgraph
- ANY /api/branchapi/ReportGraph/productsellVSbuyBarChartforBranch
- ANY /api/branchapi/ReportGraph/productsellVSbuyBarChartforweek

## /api/branchapi/Staff

- File: `application/controllers/api/branchapi/Staff.php`
- Class: `Staff`

- ANY /api/branchapi/Staff/addstaffbasicdetails
- ANY /api/branchapi/Staff/addstaffExperience
- ANY /api/branchapi/Staff/addstaffpayroll
- ANY /api/branchapi/Staff/uploadDocuments
- ANY /api/branchapi/Staff/uploadstaffProfilepicture
- ANY /api/branchapi/Staff/stafflist
- ANY /api/branchapi/Staff/staffsearchbyRole
- ANY /api/branchapi/Staff/staffsearchbyKeywords
- ANY /api/branchapi/Staff/editstaffbasicdetails
- ANY /api/branchapi/Staff/editstaffExperience
- ANY /api/branchapi/Staff/editstaffpayroll
- ANY /api/branchapi/Staff/teacherdropdown
- ANY /api/branchapi/Staff/getbasicdetailsbyID
- ANY /api/branchapi/Staff/getworkexperencebyID
- ANY /api/branchapi/Staff/getpayrollbyID
- ANY /api/branchapi/Staff/uploadstaffbyCSV
- ANY /api/branchapi/Staff/getLastStaffEMPnumber
- ANY /api/branchapi/Staff/updateStaffPassword
- ANY /api/branchapi/Staff/staff_deactive
- ANY /api/branchapi/Staff/getStaffShiftByStaffId

## /api/branchapi/Student

- File: `application/controllers/api/branchapi/Student.php`
- Class: `Student`

- ANY /api/branchapi/Student/addstudent
- ANY /api/branchapi/Student/getLastRollNumber
- ANY /api/branchapi/Student/addstudentSetp2
- ANY /api/branchapi/Student/addstudentStep3
- ANY /api/branchapi/Student/editprofile
- ANY /api/branchapi/Student/uploadprofilepic
- ANY /api/branchapi/Student/studentlist
- ANY /api/branchapi/Student/studentsearchbyClassSection
- ANY /api/branchapi/Student/studentsearchbyKeywords
- ANY /api/branchapi/Student/studentsearchbyClass
- POST /api/branchapi/Student/editstudentstep1
- ANY /api/branchapi/Student/updateEcNo
- POST /api/branchapi/Student/editstudentstep2
- ANY /api/branchapi/Student/deleteStudent
- ANY /api/branchapi/Student/studentdataforStep1
- ANY /api/branchapi/Student/studentdataforStep2
- ANY /api/branchapi/Student/skipstep3
- ANY /api/branchapi/Student/studentdataforStep3
- ANY /api/branchapi/Student/promotestudent
- ANY /api/branchapi/Student/studentHistory
- ANY /api/branchapi/Student/uploadstudentbyCSV
- ANY /api/branchapi/Student/studentDropdown
- ANY /api/branchapi/Student/studentDataExport
- ANY /api/branchapi/Student/getLaststudentRollnumber
- ANY /api/branchapi/Student/getAdmissionNumber
- ANY /api/branchapi/Student/getstudenttransferCertificateList
- ANY /api/branchapi/Student/addSibling
- ANY /api/branchapi/Student/siblingList
- ANY /api/branchapi/Student/addStudentMedicineDetails
- ANY /api/branchapi/Student/StudentMedicineDetails
- ANY /api/branchapi/Student/allStudentMedicineDetails
- ANY /api/branchapi/Student/studentAuthorizedPersons
- ANY /api/branchapi/Student/studentAuthorizedPersonslist
- ANY /api/branchapi/Student/studentGatePass
- ANY /api/branchapi/Student/studentGatePassList
- ANY /api/branchapi/Student/updateStudentGatePass
- ANY /api/branchapi/Student/getstudentInfoDetialsByEcnoMobile
- ANY /api/branchapi/Student/currentSessionStudentlist

## /api/branchapi/Topics

- File: `application/controllers/api/branchapi/Topics.php`
- Class: `Topics`

- ANY /api/branchapi/Topics/addtopic
- ANY /api/branchapi/Topics/edittopics
- ANY /api/branchapi/Topics/deletetopics
- ANY /api/branchapi/Topics/topictable
- ANY /api/branchapi/Topics/gettopicData
- ANY /api/branchapi/Topics/importTopicData
- ANY /api/branchapi/Topics/addmodule
- ANY /api/branchapi/Topics/editmodule
- ANY /api/branchapi/Topics/deletemodule
- ANY /api/branchapi/Topics/moduletable
- ANY /api/branchapi/Topics/getmoduleData
- ANY /api/branchapi/Topics/getmoduleDropdownbyClassSubject
- ANY /api/branchapi/Topics/gettopicsbyModule
- ANY /api/branchapi/Topics/assigntopicTimetable
- ANY /api/branchapi/Topics/addReminderOption
- ANY /api/branchapi/Topics/editReminderOption
- ANY /api/branchapi/Topics/deletereminder
- ANY /api/branchapi/Topics/topic_remindertable
- ANY /api/branchapi/Topics/getReminderData
- ANY /api/branchapi/Topics/add_staffTopicReminder
- ANY /api/branchapi/Topics/getTeacherDropdown

## /api/branchapi/Transport

- File: `application/controllers/api/branchapi/Transport.php`
- Class: `Transport`

- ANY /api/branchapi/Transport/addroute
- ANY /api/branchapi/Transport/editroute
- ANY /api/branchapi/Transport/routeTableList
- ANY /api/branchapi/Transport/routeShowdata
- ANY /api/branchapi/Transport/deleteroute
- ANY /api/branchapi/Transport/deletevehicle_routes
- ANY /api/branchapi/Transport/addvehicles
- ANY /api/branchapi/Transport/editvehicle
- ANY /api/branchapi/Transport/vehiclesTableList
- ANY /api/branchapi/Transport/vehiclesShowdata
- ANY /api/branchapi/Transport/deletevehicle
- ANY /api/branchapi/Transport/assignTransportRoutesStudent
- ANY /api/branchapi/Transport/updateTransportRoutesStudent
- ANY /api/branchapi/Transport/showRouteAssignStudent
- ANY /api/branchapi/Transport/routeStudentList
- ANY /api/branchapi/Transport/getrouteDropdown
- ANY /api/branchapi/Transport/getvehicleDropdown
- ANY /api/branchapi/Transport/assignedVehicleTable
- ANY /api/branchapi/Transport/assignvehicle
- ANY /api/branchapi/Transport/getchechkedVehicleData
- ANY /api/branchapi/Transport/getvehicleListByRouteId
- ANY /api/branchapi/Transport/getvehicleListByRouteIdwithCount
- ANY /api/branchapi/Transport/add_driver
- ANY /api/branchapi/Transport/edit_driver
- ANY /api/branchapi/Transport/getdriverDatabyID
- ANY /api/branchapi/Transport/deletedriver
- ANY /api/branchapi/Transport/driverDropdown
- ANY /api/branchapi/Transport/getdriverTable
- ANY /api/branchapi/Transport/assignRouteTime
- ANY /api/branchapi/Transport/editAssignRouteTime
- ANY /api/branchapi/Transport/deleteAssignRouteTime
- ANY /api/branchapi/Transport/assignRouteTimeList
- ANY /api/branchapi/Transport/routeTimetableShowdata
- ANY /api/branchapi/Transport/addstoppageToRoute
- ANY /api/branchapi/Transport/getrouteStoppageData
- ANY /api/branchapi/Transport/getrouteStoppagetable
- ANY /api/branchapi/Transport/getStoppageDropdown
- ANY /api/branchapi/Transport/getStudentlistbyVehicleID
- ANY /api/branchapi/Transport/searchTransportfeesByClassDueDate
- ANY /api/branchapi/Transport/getStudentTransportFeesDetails
- ANY /api/branchapi/Transport/removeStudentTransport

## /api/exam/Assesment

- File: `application/controllers/api/exam/Assesment.php`
- Class: `Assesment`

- ANY /api/exam/Assesment/addAssesment
- ANY /api/exam/Assesment/cloneAssesment
- ANY /api/exam/Assesment/editAssesment
- ANY /api/exam/Assesment/getAssesmentTable
- ANY /api/exam/Assesment/getAssesmentDatabyID
- ANY /api/exam/Assesment/getAssesmentDropDown
- ANY /api/exam/Assesment/deleteAssesment
- ANY /api/exam/Assesment/assesmentDropdown

## /api/exam/Exam

- File: `application/controllers/api/exam/Exam.php`
- Class: `Exam`

- ANY /api/exam/Exam/addExamSchedule
- ANY /api/exam/Exam/editExamSchedule
- ANY /api/exam/Exam/examlist
- ANY /api/exam/Exam/getExamData
- ANY /api/exam/Exam/deleteexam
- ANY /api/exam/Exam/classdropdown
- ANY /api/exam/Exam/examdropdown
- ANY /api/exam/Exam/examGroupdropdown
- ANY /api/exam/Exam/examdropdownInstraction
- ANY /api/exam/Exam/addexamMarks
- ANY /api/exam/Exam/assignCoscholasticMarks
- ANY /api/exam/Exam/getExamTypeBYExamId
- ANY /api/exam/Exam/getstudentlistforExam
- ANY /api/exam/Exam/getstudentlistforExam_backup
- ANY /api/exam/Exam/getstudentlistforCoscholastic
- ANY /api/exam/Exam/getAdmitCard
- ANY /api/exam/Exam/addGrade
- ANY /api/exam/Exam/addGradeCoScholastic
- ANY /api/exam/Exam/editGrade
- ANY /api/exam/Exam/editGradeCoScholastic
- ANY /api/exam/Exam/getGradeDatabyID
- ANY /api/exam/Exam/getCoScholasticGradeDatabyID
- ANY /api/exam/Exam/deleteGrade
- ANY /api/exam/Exam/deleteGradeCoScholastic
- ANY /api/exam/Exam/gradeDropdown
- ANY /api/exam/Exam/gradeDropdownCoScholastic
- ANY /api/exam/Exam/getgradeTable
- ANY /api/exam/Exam/getgradeTableCoScholastic
- ANY /api/exam/Exam/addExamType
- ANY /api/exam/Exam/getExamtypeTable
- ANY /api/exam/Exam/editExamtype
- ANY /api/exam/Exam/deleteExamType
- ANY /api/exam/Exam/getExamTypeDropdown
- ANY /api/exam/Exam/getExamtypebyID
- ANY /api/exam/Exam/genratemarksheet
- ANY /api/exam/Exam/getClassforAssignMarksSheetType
- ANY /api/exam/Exam/assign_marksheetClass
- ANY /api/exam/Exam/ClassforAssignMarksSheetType
- ANY /api/exam/Exam/updateExamInstraction
- ANY /api/exam/Exam/getExamInstraction
- ANY /api/exam/Exam/upload_signature
- ANY /api/exam/Exam/addExamSetting
- ANY /api/exam/Exam/getExamSettingTable
- ANY /api/exam/Exam/templeteDetails
- ANY /api/exam/Exam/studentExamRemarks
- ANY /api/exam/Exam/addExamgroup
- ANY /api/exam/Exam/getExamGrouplist
- ANY /api/exam/Exam/examSlUpdate
- ANY /api/exam/Exam/examSubjectGroup
- ANY /api/exam/Exam/examisMainadditional
- ANY /api/exam/Exam/addClassRoom
- ANY /api/exam/Exam/editClassRoom
- ANY /api/exam/Exam/listClassRoom
- ANY /api/exam/Exam/listClassRoomById
- ANY /api/exam/Exam/removeClassRoom
- ANY /api/exam/Exam/roomDropdown
- ANY /api/exam/Exam/examDropdown_new
- ANY /api/exam/Exam/remove_exam_class_room
- ANY /api/exam/Exam/reportCardSetting
- ANY /api/exam/Exam/updateAdmitCardSettings
- ANY /api/exam/Exam/getAdmitCardSettings

## /api/exam/Mark

- File: `application/controllers/api/exam/Mark.php`
- Class: `Mark`

- ANY /api/exam/Mark/getstudentMarklist
- ANY /api/exam/Mark/getstudentMarklistNew
- ANY /api/exam/Mark/getstudentMarklistBulk
- ANY /api/exam/Mark/getmarksDetailsbyID
- ANY /api/exam/Mark/getSubjectsaccordingtoExam
- ANY /api/exam/Mark/getExamSubject
- ANY /api/exam/Mark/getmarkssheetDetails
- ANY /api/exam/Mark/getmarkssheetDetailsNew
- ANY /api/exam/Mark/getmarkssheetDetailsV2

## /api/exam/Observation

- File: `application/controllers/api/exam/Observation.php`
- Class: `Observation`

- ANY /api/exam/Observation/addObservationType
- ANY /api/exam/Observation/getObservationtypeTable
- ANY /api/exam/Observation/editObservationtype
- ANY /api/exam/Observation/getObservationtypebyID
- ANY /api/exam/Observation/deleteObservationType
- ANY /api/exam/Observation/getObservationTypeDropdown
- ANY /api/exam/Observation/addObservation
- ANY /api/exam/Observation/editObservation
- ANY /api/exam/Observation/deleteObservation
- ANY /api/exam/Observation/getObservationTable
- ANY /api/exam/Observation/getObservationDatabyID
- ANY /api/exam/Observation/deleteAssesment

## /api/fess_managment/Fessnotification

- File: `application/controllers/api/fess_managment/Fessnotification.php`
- Class: `Fessnotification`

- ANY /api/fess_managment/Fessnotification/searchfeesByClassBatchDueDate

## /api/fess_managment/FessStatement

- File: `application/controllers/api/fess_managment/FessStatement.php`
- Class: `FessStatement`

- ANY /api/fess_managment/FessStatement (index)
- ANY /api/fess_managment/FessStatement/searchfeesByClassBatchDueDate
- ANY /api/fess_managment/FessStatement/searchfeesByDueDateStatus
- ANY /api/fess_managment/FessStatement/getStudentFeesDetails
- ANY /api/fess_managment/FessStatement/collect_payment
- ANY /api/fess_managment/FessStatement/collectFessmasterPayment
- ANY /api/fess_managment/FessStatement/payment_recipt
- ANY /api/fess_managment/FessStatement/getReciptDetailsFeesMaster
- ANY /api/fess_managment/FessStatement/PartiallyPaidRecipt
- ANY /api/fess_managment/FessStatement/getReciptDetailsStore
- ANY /api/fess_managment/FessStatement/getaddmissionFees
- ANY /api/fess_managment/FessStatement/PartiallyPaid
- ANY /api/fess_managment/FessStatement/PartiallyPaidFeesMaster
- ANY /api/fess_managment/FessStatement/getStudenttranstionlog
- ANY /api/fess_managment/FessStatement/branchHeader
- ANY /api/fess_managment/FessStatement/addFine
- ANY /api/fess_managment/FessStatement/editFine
- ANY /api/fess_managment/FessStatement/getfineDetailsById
- ANY /api/fess_managment/FessStatement/getfineList
- ANY /api/fess_managment/FessStatement/deleteFine

## /api/Idcard

- File: `application/controllers/api/Idcard.php`
- Class: `Idcard`

- ANY /api/Idcard (index)
- ANY /api/Idcard/Login
- ANY /api/Idcard/getIdcardDetails

## /api/marketing/Dashborad

- File: `application/controllers/api/marketing/Dashborad.php`
- Class: `DashBoard`


## /api/marketing/MarketingstaffLogin

- File: `application/controllers/api/marketing/MarketingstaffLogin.php`
- Class: `MarketingstaffLogin`

- ANY /api/marketing/MarketingstaffLogin (index)

## /api/marketing/Records

- File: `application/controllers/api/marketing/Records.php`
- Class: `Records`


## /api/payment_gateway/PaymentProcess

- File: `application/controllers/api/payment_gateway/PaymentProcess.php`
- Class: `PaymentProcess`

- ANY /api/payment_gateway/PaymentProcess (index)
- ANY /api/payment_gateway/PaymentProcess/getPaymentGatewayList
- ANY /api/payment_gateway/PaymentProcess/switchPaymentGateway
- ANY /api/payment_gateway/PaymentProcess/storebeforepaymentGateway

## /api/permission/Menu

- File: `application/controllers/api/permission/Menu.php`
- Class: `Menu`

- ANY /api/permission/Menu (index)
- ANY /api/permission/Menu/addroles
- ANY /api/permission/Menu/editroles
- ANY /api/permission/Menu/rolestableList
- ANY /api/permission/Menu/getroleDropDown
- ANY /api/permission/Menu/addBranchPermission
- ANY /api/permission/Menu/getbranchPermissionData

## /api/Public_data

- File: `application/controllers/api/Public_data.php`
- Class: `Public_data`

- ANY /api/Public_data/addenquiry
- ANY /api/Public_data/getsourceDropdown
- ANY /api/Public_data/referencedropdown
- ANY /api/Public_data/classdropdown
- ANY /api/Public_data/sectiondropdown
- ANY /api/Public_data/categoryDropdown
- ANY /api/Public_data/getAdmissionNumber
- ANY /api/Public_data/addstudentstep1
- ANY /api/Public_data/addstudentSetp2
- ANY /api/Public_data/getfeescollection
- ANY /api/Public_data/getStudentFeesDetails
- ANY /api/Public_data/getactiveSession
- ANY /api/Public_data/sendStudentPushNotifcation
- ANY /api/Public_data/sendNotifications
- ANY /api/Public_data/getstudentAttendance
- ANY /api/Public_data/updatestudentAttendance
- ANY /api/Public_data/sendwhatsappapi
- ANY /api/Public_data/getSabPaisaCallBack
- ANY /api/Public_data/studentPushnotification
- ANY /api/Public_data/getAbsentIStudentList
- ANY /api/Public_data/studentPushnotification_demo

## /api/PushNotification

- File: `application/controllers/api/PushNotification.php`
- Class: `PushNotification`


## /api/report/Activity

- File: `application/controllers/api/report/Activity.php`
- Class: `Activity`

- GET /api/report/Activity (index)

## /api/report/AdmissionReports

- File: `application/controllers/api/report/AdmissionReports.php`
- Class: `AdmissionReports`

- ANY /api/report/AdmissionReports (index)
- ANY /api/report/AdmissionReports/medicalReport
- ANY /api/report/AdmissionReports/MonthlyAdmissionCount

## /api/report/FessReports

- File: `application/controllers/api/report/FessReports.php`
- Class: `FessReports`

- ANY /api/report/FessReports (index)
- GET /api/report/FessReports/monthlyFeesCollectionAmount
- GET /api/report/FessReports/getfeesReportsForAdmin
- GET /api/report/FessReports/studentLedger

## /api/report/IncomeExpenseReports

- File: `application/controllers/api/report/IncomeExpenseReports.php`
- Class: `IncomeExpenseReports`

- ANY /api/report/IncomeExpenseReports (index)

## /api/report/LibraryReport

- File: `application/controllers/api/report/LibraryReport.php`
- Class: `LibraryReport`

- ANY /api/report/LibraryReport/libraryReport

## /api/report/PayRoleReport

- File: `application/controllers/api/report/PayRoleReport.php`
- Class: `PayRoleReport`

- ANY /api/report/PayRoleReport (index)

## /api/report/StoreReport

- File: `application/controllers/api/report/StoreReport.php`
- Class: `StoreReport`

- ANY /api/report/StoreReport/stock_report

## /api/report/TransactionReports

- File: `application/controllers/api/report/TransactionReports.php`
- Class: `TransactionReports`

- ANY /api/report/TransactionReports (index)
- ANY /api/report/TransactionReports/getTransRepoort

## /api/report/TransportReport

- File: `application/controllers/api/report/TransportReport.php`
- Class: `TransportReport`

- ANY /api/report/TransportReport (index)

## /api/sdk/AcademySetting

- File: `application/controllers/api/sdk/AcademySetting.php`
- Class: `AcademySetting`

- POST /api/sdk/AcademySetting/addsections
- POST /api/sdk/AcademySetting/editsection
- DELETE /api/sdk/AcademySetting/deletesection
- POST /api/sdk/AcademySetting/addclasses
- DELETE /api/sdk/AcademySetting/deleteclass
- POST /api/sdk/AcademySetting/addsession
- POST /api/sdk/AcademySetting/editsession
- DELETE /api/sdk/AcademySetting/deletesession
- POST /api/sdk/AcademySetting/setsession
- POST /api/sdk/AcademySetting/editclass

## /api/sdk/Menus

- File: `application/controllers/api/sdk/Menus.php`
- Class: `Menus`

- POST /api/sdk/Menus (index)

## /api/sdk/SchoolLogin

- File: `application/controllers/api/sdk/SchoolLogin.php`
- Class: `SchoolLogin`

- POST /api/sdk/SchoolLogin (index)
- POST /api/sdk/SchoolLogin/refreshToken

## /api/sdk/SdkStudent

- File: `application/controllers/api/sdk/SdkStudent.php`
- Class: `SdkStudent`

- POST /api/sdk/SdkStudent/addstudent
- POST /api/sdk/SdkStudent/updatestudent
- POST /api/sdk/SdkStudent/studentBulkAdd

## /api/Settings

- File: `application/controllers/api/Settings.php`
- Class: `Settings`

- ANY /api/Settings/getTargetExamList
- ANY /api/Settings/update_settings
- ANY /api/Settings/updateSalaryPeriod

## /api/staff/Attendence

- File: `application/controllers/api/staff/Attendence.php`
- Class: `Attendence`

- ANY /api/staff/Attendence/getStaffDropDownByRoleId
- ANY /api/staff/Attendence/stafflistforAttendenceForMultipleShift
- ANY /api/staff/Attendence/stafflistforAttendence
- ANY /api/staff/Attendence/addattendencetoStaffbyBranch
- ANY /api/staff/Attendence/addattendencetoStaffbyBranchForMultiShift
- ANY /api/staff/Attendence/addstaffAttendenceforTopic
- ANY /api/staff/Attendence/dailyAttendanceMultipleShift
- ANY /api/staff/Attendence/dailyAttendance
- ANY /api/staff/Attendence/staffMenualAttendance

## /api/staff/Login

- File: `application/controllers/api/staff/Login.php`
- Class: `Login`

- ANY /api/staff/Login/staffLogin
- ANY /api/staff/Login/checkstaffwithemail
- ANY /api/staff/Login/forgotPassword
- ANY /api/staff/Login/resetPassword

## /api/staff/principalAPP/Attendence

- File: `application/controllers/api/staff/principalAPP/Attendence.php`
- Class: `Attendence`

- GET /api/staff/principalAPP/Attendence (index)
- GET /api/staff/principalAPP/Attendence/getDailyAttendanceForMultipleShift
- GET /api/staff/principalAPP/Attendence/getAlloverAttendenceReportofStaffNew
- ANY /api/staff/principalAPP/Attendence/dailyAttendance
- ANY /api/staff/principalAPP/Attendence/staffAttendanceList

## /api/staff/principalAPP/HomeworkReport

- File: `application/controllers/api/staff/principalAPP/HomeworkReport.php`
- Class: `HomeworkReport`

- GET /api/staff/principalAPP/HomeworkReport (index)
- GET /api/staff/principalAPP/HomeworkReport/daily
- GET /api/staff/principalAPP/HomeworkReport/homeworklistmontly
- GET /api/staff/principalAPP/HomeworkReport/homeworklistDaily
- ANY /api/staff/principalAPP/HomeworkReport/employee_list

## /api/staff/principalAPP/Leave

- File: `application/controllers/api/staff/principalAPP/Leave.php`
- Class: `Leave`

- GET /api/staff/principalAPP/Leave/leaverequestTable
- ANY /api/staff/principalAPP/Leave/approveleaveRequest

## /api/staff/principalAPP/Login

- File: `application/controllers/api/staff/principalAPP/Login.php`
- Class: `Login`

- ANY /api/staff/principalAPP/Login (index)
- POST /api/staff/principalAPP/Login/checkstaffwithemail
- POST /api/staff/principalAPP/Login/forgotPassword
- ANY /api/staff/principalAPP/Login/resetPassword

## /api/staff/principalAPP/PrincipalDashboard

- File: `application/controllers/api/staff/principalAPP/PrincipalDashboard.php`
- Class: `PrincipalDashboard`

- GET /api/staff/principalAPP/PrincipalDashboard (index)
- GET /api/staff/principalAPP/PrincipalDashboard/incomeVSexpenseBarChartforBranch
- GET /api/staff/principalAPP/PrincipalDashboard/getPrinipalProfile
- GET /api/staff/principalAPP/PrincipalDashboard/list_product
- POST /api/staff/principalAPP/PrincipalDashboard/approve_product

## /api/staff/principalAPP/SendNotification

- File: `application/controllers/api/staff/principalAPP/SendNotification.php`
- Class: `SendNotification`

- POST /api/staff/principalAPP/SendNotification (index)
- GET /api/staff/principalAPP/SendNotification/noticeTable

## /api/staff/principalAPP/Staffpayrole

- File: `application/controllers/api/staff/principalAPP/Staffpayrole.php`
- Class: `Staffpayrole`

- GET /api/staff/principalAPP/Staffpayrole/getRoledropdownforBranch
- ANY /api/staff/principalAPP/Staffpayrole/staffsearchbyRole

## /api/staff/StaffDetails

- File: `application/controllers/api/staff/StaffDetails.php`
- Class: `StaffDetails`

- ANY /api/staff/StaffDetails/staffBranchdetails
- ANY /api/staff/StaffDetails/updateprofileImage
- ANY /api/staff/StaffDetails/batchdropdown
- ANY /api/staff/StaffDetails/staffclassdropdown
- ANY /api/staff/StaffDetails/sectionoftheClassforStaff
- ANY /api/staff/StaffDetails/studentdetailsforTeacher

## /api/staff/teacherAPP/AttendenceSection

- File: `application/controllers/api/staff/teacherAPP/AttendenceSection.php`
- Class: `AttendenceSection`

- GET /api/staff/teacherAPP/AttendenceSection/getclassDropdownforTeacher
- GET /api/staff/teacherAPP/AttendenceSection/getsectionDropdownforTeacher
- GET /api/staff/teacherAPP/AttendenceSection/getsectionDropdown
- GET /api/staff/teacherAPP/AttendenceSection/studentdetailsforTeacher
- GET /api/staff/teacherAPP/AttendenceSection/getAttendenceReportofstaffApp
- GET /api/staff/teacherAPP/AttendenceSection/studentlistforAttendence
- GET /api/staff/teacherAPP/AttendenceSection/studentsearchbyClassSection
- POST /api/staff/teacherAPP/AttendenceSection/studentstatusupdate
- POST /api/staff/teacherAPP/AttendenceSection/studentAttendanceNotification
- GET /api/staff/teacherAPP/AttendenceSection/removeAssignStudentSubject
- GET /api/staff/teacherAPP/AttendenceSection/getstudentClasssubjectByStudentId
- POST /api/staff/teacherAPP/AttendenceSection/unAssigneStudentSubject

## /api/staff/teacherAPP/ExamDetails

- File: `application/controllers/api/staff/teacherAPP/ExamDetails.php`
- Class: `ExamDetails`

- GET /api/staff/teacherAPP/ExamDetails/examdropdown
- GET /api/staff/teacherAPP/ExamDetails/getstudentlistforExamAssesment
- GET /api/staff/teacherAPP/ExamDetails/getstudentlistforExamV2
- POST /api/staff/teacherAPP/ExamDetails/addexamMarks
- POST /api/staff/teacherAPP/ExamDetails/addexamMarksV2
- GET /api/staff/teacherAPP/ExamDetails/getSubjectsaccordingtoExam
- GET /api/staff/teacherAPP/ExamDetails/getSubjectofTeacherAccordingtoExam
- GET /api/staff/teacherAPP/ExamDetails/getscholasticCategoryByClassId
- GET /api/staff/teacherAPP/ExamDetails/getstudentlistforCoscholastic
- GET /api/staff/teacherAPP/ExamDetails/gradeDropdownCoScholastic
- POST /api/staff/teacherAPP/ExamDetails/assignCoscholasticMarks
- GET /api/staff/teacherAPP/ExamDetails/getClassTeacherClassList
- GET /api/staff/teacherAPP/ExamDetails/getstudentListRemarks
- POST /api/staff/teacherAPP/ExamDetails/studentExamRemarks

## /api/staff/teacherAPP/Message

- File: `application/controllers/api/staff/teacherAPP/Message.php`
- Class: `Message`

- POST /api/staff/teacherAPP/Message (index)
- GET /api/staff/teacherAPP/Message/getmessagelist
- GET /api/staff/teacherAPP/Message/getStudentlistwithMessageId
- GET /api/staff/teacherAPP/Message/studentlistformessage
- GET /api/staff/teacherAPP/Message/getnotificationlist

## /api/staff/teacherAPP/Notes

- File: `application/controllers/api/staff/teacherAPP/Notes.php`
- Class: `Notes`

- POST /api/staff/teacherAPP/Notes/addNotes
- POST /api/staff/teacherAPP/Notes/updateNote
- GET /api/staff/teacherAPP/Notes/getNotedatabyID
- DELETE /api/staff/teacherAPP/Notes/deleteNotes
- GET /api/staff/teacherAPP/Notes/getnotelistByClassSection
- POST /api/staff/teacherAPP/Notes/uploadnotes

## /api/staff/teacherAPP/Noticeboard

- File: `application/controllers/api/staff/teacherAPP/Noticeboard.php`
- Class: `Noticeboard`

- GET /api/staff/teacherAPP/Noticeboard (index)

## /api/staff/teacherAPP/Payrole

- File: `application/controllers/api/staff/teacherAPP/Payrole.php`
- Class: `Payrole`

- GET /api/staff/teacherAPP/Payrole (index)
- GET /api/staff/teacherAPP/Payrole/getpayrollbyID
- GET /api/staff/teacherAPP/Payrole/getpayroleDetails
- GET /api/staff/teacherAPP/Payrole/getStaffPayroleByStaffID

## /api/staff/teacherAPP/StaffHomework

- File: `application/controllers/api/staff/teacherAPP/StaffHomework.php`
- Class: `StaffHomework`

- POST /api/staff/teacherAPP/StaffHomework/addHomework
- POST /api/staff/teacherAPP/StaffHomework/updateHomework
- ANY /api/staff/teacherAPP/StaffHomework/showHomeWork
- ANY /api/staff/teacherAPP/StaffHomework/deleteHomework
- ANY /api/staff/teacherAPP/StaffHomework/gethomeworklistByClassSection
- ANY /api/staff/teacherAPP/StaffHomework/studentsubmissionList
- ANY /api/staff/teacherAPP/StaffHomework/givemarkstoHomework

## /api/staff/teacherAPP/StaffLeave

- File: `application/controllers/api/staff/teacherAPP/StaffLeave.php`
- Class: `StaffLeave`

- GET /api/staff/teacherAPP/StaffLeave/leavetypeDropdown
- POST /api/staff/teacherAPP/StaffLeave/staffleavetypelist
- POST /api/staff/teacherAPP/StaffLeave/applyLeave
- GET /api/staff/teacherAPP/StaffLeave/leaveTable

## /api/staff/teacherAPP/StudentDetails

- File: `application/controllers/api/staff/teacherAPP/StudentDetails.php`
- Class: `StudentDetails`

- GET /api/staff/teacherAPP/StudentDetails/studentsearchbyClassSection
- GET /api/staff/teacherAPP/StudentDetails/sessiondropdown
- POST /api/staff/teacherAPP/StudentDetails/promotestudent

## /api/staff/teacherAPP/TeacherbasicDetails

- File: `application/controllers/api/staff/teacherAPP/TeacherbasicDetails.php`
- Class: `TeacherbasicDetails`

- GET /api/staff/teacherAPP/TeacherbasicDetails/teachersubjectlist
- GET /api/staff/teacherAPP/TeacherbasicDetails/getteacherSubjectsaccordingtoClass
- GET /api/staff/teacherAPP/TeacherbasicDetails/getteacherLeavedeatils
- POST /api/staff/teacherAPP/TeacherbasicDetails/update_token
- GET /api/staff/teacherAPP/TeacherbasicDetails/getTeacherProfile

## /api/student/DashBoard

- File: `application/controllers/api/student/DashBoard.php`
- Class: `DashBoard`

- ANY /api/student/DashBoard/update_token

## /api/student/Homework

- File: `application/controllers/api/student/Homework.php`
- Class: `Homework`

- GET /api/student/Homework/homeworklist
- ANY /api/student/Homework/gethomeworklistByClassSection
- ANY /api/student/Homework/uploadhomework
- ANY /api/student/Homework/submithomework
- ANY /api/student/Homework/addHomework
- ANY /api/student/Homework/updateHomework
- ANY /api/student/Homework/showHomeWork
- ANY /api/student/Homework/deleteHomework
- ANY /api/student/Homework/submissionDetails

## /api/student/Login

- File: `application/controllers/api/student/Login.php`
- Class: `Login`

- ANY /api/student/Login/StudentLogin
- ANY /api/student/Login/studentexistence
- ANY /api/student/Login/forgotpassword
- ANY /api/student/Login/resetpassword

## /api/student/Notice

- File: `application/controllers/api/student/Notice.php`
- Class: `Notice`

- ANY /api/student/Notice/noticelist

## /api/student/studentAPP/Ebooklist

- File: `application/controllers/api/student/studentAPP/Ebooklist.php`
- Class: `Ebooklist`

- GET /api/student/studentAPP/Ebooklist (index)
- GET /api/student/studentAPP/Ebooklist/getNotebookList

## /api/student/studentAPP/FeesDetails

- File: `application/controllers/api/student/studentAPP/FeesDetails.php`
- Class: `FeesDetails`

- POST /api/student/studentAPP/FeesDetails (index)
- POST /api/student/studentAPP/FeesDetails/payOnlineShortByMonths
- GET /api/student/studentAPP/FeesDetails/payment_recipt
- GET /api/student/studentAPP/FeesDetails/getReciptDetailsFeesMaster

## /api/student/studentAPP/Gallerylist

- File: `application/controllers/api/student/studentAPP/Gallerylist.php`
- Class: `Gallerylist`

- GET /api/student/studentAPP/Gallerylist/galleryCategoryTableList
- ANY /api/student/studentAPP/Gallerylist/galleryTableList

## /api/student/studentAPP/Homeworksubbmission

- File: `application/controllers/api/student/studentAPP/Homeworksubbmission.php`
- Class: `Homeworksubbmission`

- GET /api/student/studentAPP/Homeworksubbmission/homeworklist
- POST /api/student/studentAPP/Homeworksubbmission/submithomework
- ANY /api/student/studentAPP/Homeworksubbmission/downloadHomework

## /api/student/studentAPP/LibraryDetails

- File: `application/controllers/api/student/studentAPP/LibraryDetails.php`
- Class: `LibraryDetails`

- GET /api/student/studentAPP/LibraryDetails (index)

## /api/student/studentAPP/Noticeboard

- File: `application/controllers/api/student/studentAPP/Noticeboard.php`
- Class: `Noticeboard`

- GET /api/student/studentAPP/Noticeboard (index)

## /api/student/studentAPP/Notificationlist

- File: `application/controllers/api/student/studentAPP/Notificationlist.php`
- Class: `Notificationlist`

- GET /api/student/studentAPP/Notificationlist (index)

## /api/student/studentAPP/PayOnline

- File: `application/controllers/api/student/studentAPP/PayOnline.php`
- Class: `PayOnline`

- POST /api/student/studentAPP/PayOnline (index)
- ANY /api/student/studentAPP/PayOnline/payOnlineShortByMonths
- GET /api/student/studentAPP/PayOnline/getReciptDetailsFeesMaster
- ANY /api/student/studentAPP/PayOnline/collectFessmasterPayment
- ANY /api/student/studentAPP/PayOnline/storeHdfcbeforepaymentGateway

## /api/student/studentAPP/StudentAttendencedetails

- File: `application/controllers/api/student/studentAPP/StudentAttendencedetails.php`
- Class: `StudentAttendencedetails`

- GET /api/student/studentAPP/StudentAttendencedetails (index)
- GET /api/student/studentAPP/StudentAttendencedetails/getStudentAttendanceStatus
- GET /api/student/studentAPP/StudentAttendencedetails/student_mothly_attendance
- ANY /api/student/studentAPP/StudentAttendencedetails/nepalStudentList

## /api/student/studentAPP/StudentBasicDetails

- File: `application/controllers/api/student/studentAPP/StudentBasicDetails.php`
- Class: `StudentBasicDetails`

- GET /api/student/studentAPP/StudentBasicDetails/getTermsandCondition
- POST /api/student/studentAPP/StudentBasicDetails/editprofile
- GET /api/student/studentAPP/StudentBasicDetails/getprivacyPolicy
- GET /api/student/studentAPP/StudentBasicDetails/getAboutofBranch
- GET /api/student/studentAPP/StudentBasicDetails/getStudentSubjectList
- GET /api/student/studentAPP/StudentBasicDetails/getsyllabusBySubjectID
- GET /api/student/studentAPP/StudentBasicDetails/getStudentTeacherList
- GET /api/student/studentAPP/StudentBasicDetails/siblingList
- POST /api/student/studentAPP/StudentBasicDetails/studentSiblingLogin

## /api/student/studentAPP/StudentExam

- File: `application/controllers/api/student/studentAPP/StudentExam.php`
- Class: `StudentExam`

- GET /api/student/studentAPP/StudentExam (index)
- ANY /api/student/studentAPP/StudentExam/getStudentPastExams
- ANY /api/student/studentAPP/StudentExam/getMarkSheetDetailsNew

## /api/student/studentAPP/Syllabus

- File: `application/controllers/api/student/studentAPP/Syllabus.php`
- Class: `Syllabus`

- GET /api/student/studentAPP/Syllabus (index)

## /api/student/studentAPP/TransportDetails

- File: `application/controllers/api/student/studentAPP/TransportDetails.php`
- Class: `TransportDetails`

- GET /api/student/studentAPP/TransportDetails (index)
- GET /api/student/studentAPP/TransportDetails/studentRoutedetails

## /api/student/StudentDetails

- File: `application/controllers/api/student/StudentDetails.php`
- Class: `StudentDetails`

- ANY /api/student/StudentDetails/subjectlist
- ANY /api/student/StudentDetails/studentLoginCredentialList
- ANY /api/student/StudentDetails/editStudentLogInCredential
- ANY /api/student/StudentDetails/addstudentCategory
- ANY /api/student/StudentDetails/editstudentCategory
- ANY /api/student/StudentDetails/getstudentCategoryData
- ANY /api/student/StudentDetails/deletestudentCategory
- ANY /api/student/StudentDetails/studentCategoryTable
- ANY /api/student/StudentDetails/getstudentDetailsById

## /api/StudentApp

- File: `application/controllers/api/StudentApp.php`
- Class: `StudentApp`


## /api/StudentAttendace

- File: `application/controllers/api/StudentAttendace.php`
- Class: `StudentAttendace`

- ANY /api/StudentAttendace (index)
- ANY /api/StudentAttendace/studentlistforBranchbyClass
- ANY /api/StudentAttendace/addattendencebyBranch
- ANY /api/StudentAttendace/studentattendenceDetails
- ANY /api/StudentAttendace/subjectwiseAttendence
- ANY /api/StudentAttendace/getStududentMonthlyByIdforApp
- ANY /api/StudentAttendace/emergency_leave

## /api/SuperAdmin

- File: `application/controllers/api/SuperAdmin.php`
- Class: `SuperAdmin`

- ANY /api/SuperAdmin/Login
- ANY /api/SuperAdmin/states
- ANY /api/SuperAdmin/addAdmin
- ANY /api/SuperAdmin/admintable
- ANY /api/SuperAdmin/adminTableSchoolDetails
- ANY /api/SuperAdmin/getallAgentDetails
- ANY /api/SuperAdmin/getadmindata
- ANY /api/SuperAdmin/editadmin
- ANY /api/SuperAdmin/updateadminstatus
- ANY /api/SuperAdmin/upload_logo
- ANY /api/SuperAdmin/addService
- ANY /api/SuperAdmin/fetchbranchtable
- ANY /api/SuperAdmin/roleslist
- ANY /api/SuperAdmin/roleslistfosuperadmin
- ANY /api/SuperAdmin/menulist
- ANY /api/SuperAdmin/uploadFile
- ANY /api/SuperAdmin/adminDropdown
- ANY /api/SuperAdmin/getAdminReporttable
- ANY /api/SuperAdmin/getAdminbranchData
- ANY /api/SuperAdmin/getSchoolDetailsByAdminId
- ANY /api/SuperAdmin/getUpccomingPaymentForBranch
- ANY /api/SuperAdmin/updateBranchDetails
- ANY /api/SuperAdmin/getBranchDataById
- ANY /api/SuperAdmin/payingMonthlyPayment
- ANY /api/SuperAdmin/send_invoice
- ANY /api/SuperAdmin/addBranchNotification
- ANY /api/SuperAdmin/editBranchNotification
- ANY /api/SuperAdmin/deleteBranchNotifications
- ANY /api/SuperAdmin/getBranchNotificationTable
- ANY /api/SuperAdmin/getBranchNotificationDataById
- ANY /api/SuperAdmin/changeNotificationStatus
- ANY /api/SuperAdmin/addAdminExpenseHead
- ANY /api/SuperAdmin/editAdminExpenseHead
- ANY /api/SuperAdmin/deleteAdminExpenseHead
- ANY /api/SuperAdmin/getAdminExpenseHeadById
- ANY /api/SuperAdmin/getAdminExpenseTable
- ANY /api/SuperAdmin/getAdminExpenseDropdown
- ANY /api/SuperAdmin/getAdminSchoolDropdown
- ANY /api/SuperAdmin/addExpense
- ANY /api/SuperAdmin/getExpenseTable
- ANY /api/SuperAdmin/addAdminIncomeHead
- ANY /api/SuperAdmin/getAdminIncomeTable
- ANY /api/SuperAdmin/editAdminIncomeHead
- ANY /api/SuperAdmin/getAdminIncomeHeadById
- ANY /api/SuperAdmin/deleteAdminIncomeHead
- ANY /api/SuperAdmin/getAdminIncomeDropdown
- ANY /api/SuperAdmin/getAgentPaymentsPerSchool
- ANY /api/SuperAdmin/getInvoiceAgentCommission
- ANY /api/SuperAdmin/addInfoCategory
- ANY /api/SuperAdmin/editInfoCategory
- ANY /api/SuperAdmin/getInfoCategoryDropDown
- ANY /api/SuperAdmin/getInfoCatTable
- ANY /api/SuperAdmin/getInfoCatDataById
- ANY /api/SuperAdmin/deleteInfoCategory
- ANY /api/SuperAdmin/addInfoSubCategory
- ANY /api/SuperAdmin/editInfoSubCategory
- ANY /api/SuperAdmin/getSubCatDataById
- ANY /api/SuperAdmin/InfoSubCategoryTable
- ANY /api/SuperAdmin/Dashboard
- ANY /api/SuperAdmin/firebaseJsonUpload
- ANY /api/SuperAdmin/payingAgentCommission

## /api/SuperadminAPI/BranchMarksheet

- File: `application/controllers/api/SuperadminAPI/BranchMarksheet.php`
- Class: `BranchMarksheet`

- ANY /api/SuperadminAPI/BranchMarksheet/classdropdownlist
- ANY /api/SuperadminAPI/BranchMarksheet/examdropdown

## /api/Timetable

- File: `application/controllers/api/Timetable.php`
- Class: `Timetable`

- POST /api/Timetable/save
- GET /api/Timetable/classTimetable
- GET /api/Timetable/teacherTimetable
- DELETE /api/Timetable/deleteTimetable

## /api/branchapi/transport (human-readable bulk assignment)

- File: `application/controllers/api/branchapi/TransportBulkUpload.php`
- Class: `TransportBulkUpload`
- Business logic: `application/libraries/TransportBulkAssignService.php`

Admission No / Route / Vehicle / Stop by name instead of database ids - see the class docblock for the validate -> preview -> confirm workflow. Existing id-based endpoints (`assignTransportRoutesStudentBulk`, `uploadroutebyCSV`) are unchanged.

- GET /api/branchapi/transport/downloadBulkTemplate - dynamic .xlsx template (Transport Assignment/Students/Routes/Vehicles/Stops/Instructions sheets) for this branch
- POST /api/branchapi/transport/validateBulkUpload - upload the filled .xlsx (`file`), get back a per-row preview (no writes)
- POST /api/branchapi/transport/confirmBulkImport - body `{rows, duplicate_action}` (rows = the array validateBulkUpload returned; duplicate_action = `skip`|`update`); re-validates and imports inside one transaction
- POST /api/branchapi/transport/downloadBulkErrorReport - body `{rows}`; streams an .xlsx of the non-valid rows for correction
- POST /api/branchapi/transport/assignTransportRoutesManualBulk - body `{admission_nos, route, vehicle, stop, start_date, transport_fee, duplicate_action}`; same import logic as the Excel path, without a file

