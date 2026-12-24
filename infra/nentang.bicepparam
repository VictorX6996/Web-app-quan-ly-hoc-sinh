// Giá trị do infra/trienkhai.ps1 hỏi rồi truyền qua biến môi trường, không ghi ra tệp
using 'nentang.bicep'

param khuVuc = readEnvironmentVariable('SK_KHUVUC')
param khoGithub = readEnvironmentVariable('SK_KHO')
param githubSubject = readEnvironmentVariable('SK_SUBJECT')
param khoaSsh = readEnvironmentVariable('SK_SSH')
param matKhauQuanTri = readEnvironmentVariable('SK_MATKHAU')
param nganHangBin = readEnvironmentVariable('SK_BIN')
param nganHangStk = readEnvironmentVariable('SK_STK')
param nganHangTen = readEnvironmentVariable('SK_TEN')
